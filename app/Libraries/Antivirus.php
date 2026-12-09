<?php

namespace App\Libraries;

use App\Models\SettingModel;

/**
 * Pemindai virus untuk berkas yang diunggah.
 *
 * Mesin (urutan pada mode "auto"):
 *   1. ClamAV lewat socket clamd (unix/tcp, protokol INSTREAM)  -> tidak butuh exec(), cocok untuk hosting
 *   2. ClamAV lewat biner clamdscan / clamscan (proc_open)
 *   3. Heuristik bawaan (PHP murni) bila ClamAV tidak tersedia / gagal
 *
 * Heuristik adalah pemindai berbasis pola — BUKAN pengganti antivirus sungguhan. Ia menangkap
 * berkas uji EICAR, webshell/kode PHP tersembunyi, executable yang menyamar, skrip berbahaya,
 * PDF aktif, makro tersembunyi, SVG berskrip, arsip berisi executable berekstensi ganda, dan bom ZIP.
 */
class Antivirus
{
    public const MODES = ['auto', 'clamav', 'heuristic'];

    /** Jendela baca heuristik: kepala berkas + ekor berkas bila lebih besar. */
    private const HEAD_BYTES = 6291456; // 6 MB
    private const TAIL_BYTES = 524288;  // 512 KB

    private const SOCKET_CANDIDATES = [
        'tcp://127.0.0.1:3310',
        'unix:///var/run/clamav/clamd.ctl',
        'unix:///run/clamav/clamd.ctl',
        'unix:///var/run/clamd.scan/clamd.sock',
        'unix:///run/clamd.scan/clamd.sock',
        'unix:///tmp/clamd.socket',
    ];

    private const BIN_DIRS = ['/usr/bin', '/usr/local/bin', '/usr/sbin', '/opt/clamav/bin', '/opt/homebrew/bin'];

    private const TEXT_EXT = ['txt', 'md', 'markdown', 'log', 'csv', 'tsv', 'json', 'xml', 'ini', 'conf', 'yaml', 'yml', 'sql', 'html', 'htm', 'css', 'js', 'ts', 'py', 'java', 'c', 'cpp', 'h', 'tpl', 'twig'];
    private const SCRIPT_EXT = ['js', 'jse', 'vbs', 'vbe', 'wsf', 'wsh', 'ps1', 'psm1', 'bat', 'cmd', 'hta', 'sh', 'py', 'txt', ''];
    private const NATIVE_EXT = ['exe', 'dll', 'sys', 'scr', 'com', 'so', 'bin', 'elf', 'o', 'a', 'msi', 'ocx', 'cpl', 'drv', 'efi', 'dylib', 'ko', 'out', 'axf', 'mui', 'apk', 'dex', 'class', 'node', 'pyd', 'lib', 'img', 'iso', 'dmg'];
    private const IMAGE_EXT = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'ico', 'tif', 'tiff'];
    private const WIN_EXEC = ['exe', 'scr', 'pif', 'com', 'hta', 'vbs', 'vbe', 'jse', 'wsf', 'bat', 'cmd', 'ps1', 'lnk', 'msi', 'dll', 'cpl'];
    private const WIN_EXEC_STRICT = ['scr', 'pif', 'hta', 'vbs', 'vbe', 'jse', 'wsf', 'lnk', 'cpl'];

    // ------------------------------------------------------------------
    // Pengaturan
    // ------------------------------------------------------------------

    /** @return array{enabled:bool,mode:string,clamd:string,clamscan:string,timeout:int,max_mb:int,always_heuristic:bool} */
    public static function settings(): array
    {
        $mode = (string) SettingModel::get('av_mode', 'auto');

        return [
            'enabled'  => SettingModel::get('av_enabled', '1') === '1',
            'mode'     => in_array($mode, self::MODES, true) ? $mode : 'auto',
            'clamd'    => trim((string) SettingModel::get('av_clamd', '')),
            'clamscan' => trim((string) SettingModel::get('av_clamscan', '')),
            'timeout'  => max(5, min(300, (int) SettingModel::get('av_timeout', '30'))),
            'max_mb'   => max(1, min(4096, (int) SettingModel::get('av_max_mb', '256'))),
            'always_heuristic' => SettingModel::get('av_always_heuristic', '1') === '1',
        ];
    }

    // ------------------------------------------------------------------
    // Pemindaian
    // ------------------------------------------------------------------

    /**
     * Pindai satu berkas.
     *
     * @return array{status:string,engine:string,signature:?string,fallback:bool,note:?string}
     *         status: clean | infected | skipped
     */
    public function scan(string $path, string $name, ?array $s = null): array
    {
        $s ??= self::settings();
        $res = ['status' => 'clean', 'engine' => 'none', 'signature' => null, 'fallback' => false, 'note' => null];

        if (! $s['enabled']) {
            return ['status' => 'skipped', 'note' => 'Pemindaian virus dimatikan.'] + $res;
        }
        $size = (int) @filesize($path);
        if ($size > $s['max_mb'] * 1048576) {
            return ['status' => 'skipped', 'note' => 'Berkas melebihi batas ukuran pemindaian (' . $s['max_mb'] . ' MB).'] + $res;
        }

        if ($s['mode'] !== 'heuristic') {
            $clam = $this->scanClamav($path, $s);
            if ($clam['ok']) {
                if ($clam['infected']) {
                    return ['status' => 'infected', 'engine' => $clam['engine'], 'signature' => $clam['signature'], 'fallback' => false, 'note' => null];
                }
                // ClamAV bersih: heuristik tetap dijalankan sebagai lapisan kedua (ClamAV bisa saja memakai database tidak lengkap).
                if ($s['always_heuristic'] && ($h = $this->heuristic($path, $name)) !== null) {
                    return ['status' => 'infected', 'engine' => 'heuristic', 'signature' => $h, 'fallback' => false, 'note' => 'Lolos ClamAV, terdeteksi heuristik.'];
                }

                return ['status' => 'clean', 'engine' => $clam['engine'], 'signature' => null, 'fallback' => false, 'note' => null];
            }
            $res['fallback'] = true;
            $res['note']     = 'ClamAV tidak tersedia (' . $clam['error'] . '); memakai heuristik.';
        }

        $h = $this->heuristic($path, $name);
        $res['engine'] = 'heuristic';
        if ($h !== null) {
            $res['status']    = 'infected';
            $res['signature'] = $h;
        }

        return $res;
    }

    // ------------------------------------------------------------------
    // ClamAV
    // ------------------------------------------------------------------

    /**
     * Deteksi ketersediaan ClamAV (untuk tombol "Uji ClamAV").
     *
     * @return array{available:bool,via:?string,endpoint:?string,version:?string,tried:list<string>,error:?string}
     */
    public function detectClamav(?array $s = null): array
    {
        $s    ??= self::settings();
        $out  = ['available' => false, 'via' => null, 'endpoint' => null, 'version' => null, 'tried' => [], 'error' => null];
        $errs = [];

        // 1. socket clamd
        $endpoints = $s['clamd'] !== '' ? [$this->normalizeEndpoint($s['clamd'])] : self::SOCKET_CANDIDATES;
        foreach ($endpoints as $ep) {
            $out['tried'][] = $ep;
            $r = $this->clamdCommand($ep, "zVERSION\0", 3);
            if ($r !== null && stripos($r, 'clamav') !== false) {
                return ['available' => true, 'via' => 'socket', 'endpoint' => $ep, 'version' => trim($r, "\0 \n"), 'error' => null] + $out;
            }
            $r = $this->clamdCommand($ep, "zPING\0", 3);
            if ($r !== null && trim($r, "\0 \n") === 'PONG') {
                return ['available' => true, 'via' => 'socket', 'endpoint' => $ep, 'version' => 'clamd (PONG)', 'error' => null] + $out;
            }
        }
        $errs[] = 'socket clamd tidak menjawab';

        // 2. biner
        if (! $this->canExec()) {
            $errs[] = 'proc_open dinonaktifkan oleh hosting';
        } else {
            foreach ($this->binaryCandidates($s) as $bin) {
                $out['tried'][] = $bin;
                $r = $this->runProcess([$bin, '--version'], 8);
                if ($r !== null && $r['code'] === 0 && stripos($r['out'], 'clamav') !== false) {
                    return ['available' => true, 'via' => 'binary', 'endpoint' => $bin, 'version' => trim(strtok($r['out'], "\n")), 'error' => null] + $out;
                }
            }
            $errs[] = 'biner clamdscan/clamscan tidak ditemukan';
        }
        $out['error'] = implode('; ', $errs);

        return $out;
    }

    /** @return array{ok:bool,infected:bool,signature:?string,engine:string,error:string} */
    private function scanClamav(string $path, array $s): array
    {
        $fail = static fn (string $e): array => ['ok' => false, 'infected' => false, 'signature' => null, 'engine' => 'clamav', 'error' => $e];
        $errs = [];

        $endpoints = $s['clamd'] !== '' ? [$this->normalizeEndpoint($s['clamd'])] : self::SOCKET_CANDIDATES;
        foreach ($endpoints as $ep) {
            $r = $this->clamdInstream($ep, $path, $s['timeout']);
            if ($r === null) {
                continue; // tidak terhubung -> coba kandidat berikutnya
            }
            $r = trim($r, "\0 \n");
            if (preg_match('/:\s*(.+?)\s+FOUND$/', $r, $m)) {
                return ['ok' => true, 'infected' => true, 'signature' => $m[1], 'engine' => 'clamav-socket', 'error' => ''];
            }
            if (preg_match('/:\s*OK$/', $r)) {
                return ['ok' => true, 'infected' => false, 'signature' => null, 'engine' => 'clamav-socket', 'error' => ''];
            }
            $errs[] = 'clamd: ' . mb_substr($r, 0, 80);
            break; // clamd menjawab tetapi galat (mis. batas StreamMaxLength) -> jangan ulangi
        }

        if ($errs === [] && $this->canExec()) {
            foreach ($this->binaryCandidates($s) as $bin) {
                $isDaemon = str_contains(basename($bin), 'clamdscan');
                $args     = $isDaemon ? [$bin, '--no-summary', '--stream', $path] : [$bin, '--no-summary', '--stdout', $path];
                $r        = $this->runProcess($args, $s['timeout']);
                if ($r === null) {
                    continue;
                }
                if ($r['code'] === 1 && preg_match('/:\s*(.+?)\s+FOUND/m', $r['out'], $m)) {
                    return ['ok' => true, 'infected' => true, 'signature' => $m[1], 'engine' => 'clamav-binary', 'error' => ''];
                }
                if ($r['code'] === 0) {
                    return ['ok' => true, 'infected' => false, 'signature' => null, 'engine' => 'clamav-binary', 'error' => ''];
                }
                $errs[] = basename($bin) . ' kode ' . $r['code'];
            }
        }

        return $fail($errs ? implode('; ', $errs) : 'clamd/clamscan tidak ditemukan');
    }

    private function normalizeEndpoint(string $v): string
    {
        $v = trim($v);
        if (str_starts_with($v, '/')) {
            return 'unix://' . $v;
        }
        if (preg_match('~^[\w.\-]+:\d+$~', $v)) {
            return 'tcp://' . $v;
        }

        return $v;
    }

    private function openSocket(string $endpoint, int $timeout)
    {
        if (! function_exists('stream_socket_client') || ! preg_match('~^(tcp|unix)://~', $endpoint)) {
            return null;
        }
        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client($endpoint, $errno, $errstr, 2);
        if (! is_resource($fp)) {
            return null;
        }
        stream_set_timeout($fp, $timeout);

        return $fp;
    }

    private function clamdCommand(string $endpoint, string $cmd, int $timeout): ?string
    {
        $fp = $this->openSocket($endpoint, $timeout);
        if ($fp === null) {
            return null;
        }
        @fwrite($fp, $cmd);
        $resp = $this->readUntilNul($fp);
        @fclose($fp);

        return $resp;
    }

    /** Kirim berkas dengan INSTREAM. Null bila tidak terhubung. */
    private function clamdInstream(string $endpoint, string $path, int $timeout): ?string
    {
        $fp = $this->openSocket($endpoint, $timeout);
        if ($fp === null) {
            return null;
        }
        $in = @fopen($path, 'rb');
        if ($in === false) {
            @fclose($fp);

            return 'ERROR: tidak dapat membaca berkas';
        }
        $ok = @fwrite($fp, "zINSTREAM\0") !== false;
        while ($ok && ! feof($in)) {
            $buf = fread($in, 65536);
            if ($buf === false || $buf === '') {
                break;
            }
            if (@fwrite($fp, pack('N', strlen($buf)) . $buf) === false) {
                $ok = false; // clamd menutup koneksi (mis. melewati StreamMaxLength); baca balasannya saja
            }
        }
        if ($ok) {
            @fwrite($fp, pack('N', 0));
        }
        fclose($in);
        $resp = $this->readUntilNul($fp);
        @fclose($fp);

        return $resp === '' || $resp === null ? 'ERROR: tidak ada balasan' : $resp;
    }

    private function readUntilNul($fp): string
    {
        $resp = '';
        while (! feof($fp)) {
            $chunk = fread($fp, 4096);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $resp .= $chunk;
            if (str_contains($chunk, "\0") || strlen($resp) > 8192) {
                break;
            }
        }

        return $resp;
    }

    private function canExec(): bool
    {
        if (! function_exists('proc_open')) {
            return false;
        }
        $dis = array_map('trim', explode(',', (string) ini_get('disable_functions')));

        return ! in_array('proc_open', $dis, true);
    }

    /** @return list<string> */
    private function binaryCandidates(array $s): array
    {
        $list = [];
        if ($s['clamscan'] !== '') {
            $list[] = $s['clamscan'];
        } else {
            foreach (['clamdscan', 'clamscan'] as $b) {
                foreach (self::BIN_DIRS as $d) {
                    $list[] = $d . '/' . $b;
                }
            }
        }

        return array_values(array_filter($list, static fn ($p) => @is_file($p) && @is_executable($p)));
    }

    /** @return array{code:int,out:string}|null */
    private function runProcess(array $cmd, int $timeout): ?array
    {
        $p = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($p)) {
            return null;
        }
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $out = '';
        $end = microtime(true) + $timeout;
        while (true) {
            $st   = proc_get_status($p);
            $out .= (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
            if (! $st['running']) {
                break;
            }
            if (microtime(true) > $end) {
                proc_terminate($p, 9);
                proc_close($p);

                return null;
            }
            usleep(50000);
        }
        $out .= (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
        $code = (int) $st['exitcode'];
        foreach ($pipes as $pp) {
            @fclose($pp);
        }
        $close = proc_close($p);
        if ($code < 0) {
            $code = $close;
        }

        return ['code' => $code, 'out' => mb_substr($out, 0, 4000)];
    }

    // ------------------------------------------------------------------
    // Heuristik
    // ------------------------------------------------------------------

    /** String uji EICAR (dirangkai agar berkas sumber ini sendiri tidak dianggap virus). */
    public static function eicar(): string
    {
        return 'X5O!P%@AP[4\\PZX54(P^)7CC)7}$' . 'EICAR-STANDARD-ANTIVIRUS-TEST-FILE!' . '$H+H*';
    }

    /** Nama tanda deteksi, atau null bila bersih. */
    public function heuristic(string $path, string $name): ?string
    {
        $fp = @fopen($path, 'rb');
        if ($fp === false) {
            return null;
        }
        $size = (int) @filesize($path);
        $head = (string) fread($fp, self::HEAD_BYTES);
        $tail = '';
        if ($size > self::HEAD_BYTES + self::TAIL_BYTES) {
            fseek($fp, -self::TAIL_BYTES, SEEK_END);
            $tail = (string) fread($fp, self::TAIL_BYTES);
        }
        fclose($fp);
        $data = $head . $tail;
        $ext  = mb_strtolower((string) pathinfo($name, PATHINFO_EXTENSION));

        // 1. EICAR
        if (str_contains($data, self::eicar())) {
            return 'Eicar-Test-Signature';
        }

        // 2. Executable yang menyamar
        if (! in_array($ext, self::NATIVE_EXT, true) && $this->isNativeExecutable($head)) {
            return 'Heuristic.DisguisedExecutable';
        }

        // 3. Webshell / kode PHP tersembunyi
        $isText = in_array($ext, self::TEXT_EXT, true);
        if (preg_match('/FilesMan|c99shell|r57shell|b374k|Web Shell by|WSO\s*\d\.\d|Priv8 Shell/i', $data)) {
            return 'Heuristic.Webshell.Marker';
        }
        if (! $isText && preg_match('/<\?(php|=)/i', $data)) {
            foreach ([
                '/eval\s*\(\s*(base64_decode|gzinflate|gzuncompress|str_rot13|stripslashes)\s*\(/i',
                '/\b(assert|eval|system|passthru|shell_exec|exec|popen|proc_open)\s*\(\s*\$_(GET|POST|REQUEST|COOKIE|SERVER)/i',
                '/\$_(GET|POST|REQUEST|COOKIE)\s*\[[^\]]*\]\s*\(/',
                '/preg_replace\s*\(\s*([\'"])\/[^\'"]*\/e\1/i',
                '/base64_decode\s*\(\s*[\'"][A-Za-z0-9+\/=]{200,}/',
            ] as $re) {
                if (preg_match($re, $data)) {
                    return 'Heuristic.Webshell.PHP';
                }
            }
        }

        // 4. Skrip berbahaya
        if (in_array($ext, self::SCRIPT_EXT, true) || $isText) {
            $sig = $this->scriptSignature($data);
            if ($sig !== null) {
                return $sig;
            }
        }

        // 5. PDF aktif
        if (str_starts_with(ltrim($head), '%PDF') || $ext === 'pdf') {
            // Nama PDF boleh disamarkan dengan kode heks (/J#61vaScript) — normalkan dulu.
            $pdf = str_contains($data, '#') ? preg_replace_callback('/#([0-9a-fA-F]{2})/', static fn ($m) => chr(hexdec($m[1])), $data) : $data;
            if (preg_match('~/Launch\b~', $pdf)) {
                return 'Heuristic.PDF.Launch';
            }
            if (preg_match('~/(JavaScript|JS)\b~', $pdf)) {
                return 'Heuristic.PDF.JavaScript';
            }
        }

        // 6. SVG berskrip
        if ($ext === 'svg' || stripos($head, '<svg') !== false && $isText === false && in_array($ext, ['svg', ''], true)) {
            if (preg_match('/<script\b|\son[a-z]+\s*=|javascript:/i', $data)) {
                return 'Heuristic.SVG.Script';
            }
        }

        // 7. Arsip ZIP / OOXML
        if (str_starts_with($head, "PK\x03\x04") || str_starts_with($head, "PK\x05\x06")) {
            $sig = $this->zipSignature($path, $ext);
            if ($sig !== null) {
                return $sig;
            }
        }

        return null;
    }

    private function isNativeExecutable(string $head): bool
    {
        if (str_starts_with($head, "\x7fELF")) {
            return true;
        }
        if (in_array(substr($head, 0, 4), ["\xfe\xed\xfa\xce", "\xfe\xed\xfa\xcf", "\xce\xfa\xed\xfe", "\xcf\xfa\xed\xfe", "\xca\xfe\xba\xbe"], true)) {
            // 0xCAFEBABE juga dipakai berkas .class Java; keduanya bukan berkas yang wajar berekstensi gambar/dokumen.
            return true;
        }
        if (str_starts_with($head, 'MZ') && strlen($head) > 0x40) {
            $off = unpack('V', substr($head, 0x3C, 4))[1] ?? 0;
            if ($off > 0 && $off < strlen($head) - 4 && substr($head, $off, 4) === "PE\0\0") {
                return true;
            }
        }

        return false;
    }

    private function scriptSignature(string $d): ?string
    {
        $rules = [
            'Heuristic.Script.PowerShellEncoded' => '/powershell(\.exe)?[^\r\n]{0,80}\s-(enc|encodedcommand|e)\s+[A-Za-z0-9+\/=]{40,}/i',
            'Heuristic.Script.PowerShellDropper' => '/(DownloadString|DownloadFile|Invoke-WebRequest|Net\.WebClient)[\s\S]{0,300}(IEX|Invoke-Expression|Start-Process|-WindowStyle\s+Hidden)/i',
            'Heuristic.Script.Base64Exec'        => '/FromBase64String[\s\S]{0,300}(IEX|Invoke-Expression)/i',
            'Heuristic.Script.WScriptDropper'    => '/WScript\.Shell[\s\S]{0,400}(ADODB\.Stream|MSXML2\.(Server)?XMLHTTP|WinHttp\.WinHttpRequest)|(ADODB\.Stream|MSXML2\.(Server)?XMLHTTP)[\s\S]{0,400}WScript\.Shell/i',
            'Heuristic.Script.Mshta'             => '/mshta(\.exe)?\s+(https?:|vbscript:|javascript:)/i',
            'Heuristic.Script.LOLBin'            => '/(certutil[^\r\n]{0,40}-urlcache|bitsadmin[^\r\n]{0,40}\/transfer)[^\r\n]{0,200}https?:/i',
            'Heuristic.Script.JSEval'            => '/eval\s*\(\s*(unescape|atob|String\.fromCharCode)\s*\([^)]{200,}\)/i',
        ];
        foreach ($rules as $sig => $re) {
            if (preg_match($re, $d)) {
                return $sig;
            }
        }

        return null;
    }

    private function zipSignature(string $path, string $ext, int $depth = 0): ?string
    {
        if (! class_exists(\ZipArchive::class)) {
            return null;
        }
        $z = new \ZipArchive();
        if ($z->open($path, \ZipArchive::RDONLY) !== true) {
            return null;
        }
        $n       = min($z->numFiles, 2000);
        $total   = 0.0;
        $comp    = 0.0;
        $ooxml   = in_array($ext, ['docx', 'xlsx', 'pptx', 'docm', 'xlsm', 'pptm', 'odt', 'ods', 'odp'], true);
        $scanned = 0;
        $result  = null;

        for ($i = 0; $i < $n && $result === null; $i++) {
            $st = $z->statIndex($i);
            if ($st === false) {
                continue;
            }
            $total += $st['size'];
            $comp  += $st['comp_size'];
            $ename  = str_replace('\\', '/', (string) $st['name']);
            $base   = basename($ename);
            $parts  = explode('.', mb_strtolower($base));
            $eext   = count($parts) > 1 ? end($parts) : '';

            if ($ooxml && str_ends_with(mb_strtolower($ename), 'vbaproject.bin') && ! in_array($ext, ['docm', 'xlsm', 'pptm'], true)) {
                $result = 'Heuristic.Office.HiddenMacro';
                break;
            }
            if (! $ooxml) {
                if (count($parts) > 2 && in_array($eext, self::WIN_EXEC, true) && in_array($parts[count($parts) - 2], ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'txt', 'zip', 'rar', 'mp3', 'mp4'], true)) {
                    $result = 'Heuristic.Archive.DoubleExtension';
                    break;
                }
                if (in_array($eext, self::WIN_EXEC_STRICT, true)) {
                    $result = 'Heuristic.Archive.RiskyScript';
                    break;
                }
            }
            // Isi entri kecil: EICAR atau executable yang menyamar sebagai dokumen/gambar.
            if ($scanned < 100 && $st['size'] > 0 && $st['size'] <= 2097152 && substr($ename, -1) !== '/') {
                $scanned++;
                $content = $z->getFromIndex($i, 2097152);
                if (is_string($content)) {
                    if (str_contains($content, self::eicar())) {
                        $result = 'Eicar-Test-Signature';
                    } elseif ($depth < 2 && str_starts_with($content, "PK\x03\x04")) {
                        // Arsip di dalam arsip: periksa isinya juga (maks. 2 tingkat).
                        $tmp = tempnam(sys_get_temp_dir(), 'avz');
                        if ($tmp !== false) {
                            file_put_contents($tmp, $content);
                            $result = $this->zipSignature($tmp, $eext, $depth + 1);
                            @unlink($tmp);
                        }
                    } elseif (! in_array($eext, self::NATIVE_EXT, true) && $this->isNativeExecutable(substr($content, 0, 4096))
                        && in_array($eext, array_merge(self::IMAGE_EXT, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'txt', 'mp3', 'mp4']), true)) {
                        $result = 'Heuristic.Archive.DisguisedExecutable';
                    }
                }
            }
        }
        $z->close();

        if ($result === null && ($total > 21474836480.0 || ($total > 1073741824.0 && $comp > 0 && $total / $comp > 1000))) {
            $result = 'Heuristic.Archive.Bomb';
        }

        return $result;
    }
}

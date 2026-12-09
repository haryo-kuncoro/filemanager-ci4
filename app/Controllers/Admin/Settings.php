<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\Antivirus;
use App\Libraries\FileException;
use App\Libraries\LogoImage;
use App\Models\ActivityLogModel;
use App\Models\SettingModel;

/** Pengaturan aplikasi. Rute dilindungi izin settings.manage. */
class Settings extends BaseController
{
    public function index()
    {
        $ready = db_connect()->tableExists('settings');

        return view('admin/settings/index', [
            'title'   => 'Pengaturan',
            'ready'   => $ready,
            'logoUrl' => $ready ? SettingModel::logoUrl() : null,
            'maxKb'   => (int) (LogoImage::MAX_BYTES / 1024),
            'av'      => Antivirus::settings(),
            'captcha' => \App\Libraries\LoginCaptcha::enabled(),
            'avFns'   => [
                'socket' => function_exists('stream_socket_client'),
                'exec'   => function_exists('proc_open') && ! in_array('proc_open', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true),
                'zip'    => class_exists(\ZipArchive::class),
            ],
        ]);
    }

    public function saveLoginSecurity()
    {
        if (! db_connect()->tableExists('settings')) {
            return redirect()->back()->with('error', 'Struktur database belum diperbarui. Buka Administrasi → Pembaruan Database.');
        }
        SettingModel::set('captcha_enabled', $this->request->getPost('captcha_enabled') ? '1' : '0');
        ActivityLogModel::record('settings_login_update', $this->auth->user(), null, 'login', ['captcha' => (bool) $this->request->getPost('captcha_enabled')]);

        return redirect()->to(site_url('admin/settings'))->with('success', 'Pengaturan keamanan login disimpan.');
    }

    public function saveAntivirus()
    {
        if (! db_connect()->tableExists('settings')) {
            return redirect()->back()->with('error', 'Struktur database belum diperbarui. Buka Administrasi → Pembaruan Database.');
        }
        $mode = (string) $this->request->getPost('av_mode');
        if (! in_array($mode, Antivirus::MODES, true)) {
            $mode = 'auto';
        }
        $clamd = trim((string) $this->request->getPost('av_clamd'));
        if ($clamd !== '' && ! preg_match('~^(unix://)?/[\w./\-]+$|^(tcp://)?[\w.\-]+:\d{1,5}$~', $clamd)) {
            return redirect()->back()->withInput()->with('error', 'Alamat clamd tidak valid. Contoh: 127.0.0.1:3310 atau /var/run/clamav/clamd.ctl');
        }
        $bin = trim((string) $this->request->getPost('av_clamscan'));
        if ($bin !== '' && ! preg_match('~^/[\w./\-]+$~', $bin)) {
            return redirect()->back()->withInput()->with('error', 'Path biner ClamAV tidak valid. Contoh: /usr/bin/clamscan');
        }
        SettingModel::set('av_enabled', $this->request->getPost('av_enabled') ? '1' : '0');
        SettingModel::set('av_mode', $mode);
        SettingModel::set('av_always_heuristic', $this->request->getPost('av_always_heuristic') ? '1' : '0');
        SettingModel::set('av_clamd', $clamd);
        SettingModel::set('av_clamscan', $bin);
        SettingModel::set('av_timeout', (string) max(5, min(300, (int) $this->request->getPost('av_timeout'))));
        SettingModel::set('av_max_mb', (string) max(1, min(4096, (int) $this->request->getPost('av_max_mb'))));
        ActivityLogModel::record('settings_av_update', $this->auth->user(), null, 'antivirus', ['mode' => $mode]);

        return redirect()->to(site_url('admin/settings'))->with('success', 'Pengaturan antivirus disimpan.');
    }

    /** Uji ketersediaan ClamAV + uji deteksi (berkas EICAR) memakai pengaturan yang tersimpan. JSON. */
    public function testAntivirus()
    {
        $av   = new Antivirus();
        $s    = Antivirus::settings();
        $s['enabled'] = true; // uji tetap berjalan walau pemindaian dimatikan
        $det  = $av->detectClamav($s);

        $tmp  = rtrim(service('storage')->tmpDir(), '/\\');
        @mkdir($tmp, 0775, true);
        $f    = $tmp . DIRECTORY_SEPARATOR . 'avtest_' . bin2hex(random_bytes(6));
        file_put_contents($f, Antivirus::eicar());
        $eicar = $av->scan($f, 'eicar.com.txt', $s);
        file_put_contents($f, "%PDF-1.4\n1 0 obj<</Type/Catalog/OpenAction<</S/JavaScript/JS(app.alert('uji'))>>>>endobj\n");
        $pdfjs = $av->scan($f, 'uji.pdf', $s)['status'] === 'infected';
        file_put_contents($f, 'Berkas uji bersih.');
        $clean = $av->scan($f, 'bersih.txt', $s);
        @unlink($f);

        $using = $eicar['engine'];
        ActivityLogModel::record('settings_av_test', $this->auth->user(), null, 'antivirus', ['clamav' => $det['available'], 'engine' => $using]);

        return $this->response->setJSON([
            'ok'        => true,
            'clamav'    => $det,
            'engine'    => $using,
            'fallback'  => $eicar['fallback'],
            'eicar'     => $eicar['status'] === 'infected' ? 'terdeteksi (' . $eicar['signature'] . ')' : 'TIDAK terdeteksi',
            'clean_ok'  => $clean['status'] === 'clean',
            'mode'      => $s['mode'],
            'hook'      => method_exists(\App\Libraries\FileService::class, 'engineLabel'),
            'enabled'   => Antivirus::settings()['enabled'],
            'pdfjs'     => $pdfjs,
            'csrf'      => csrf_hash(),
        ]);
    }

    public function uploadLogo()
    {
        if (! db_connect()->tableExists('settings')) {
            return redirect()->back()->with('error', 'Struktur database belum diperbarui. Buka Administrasi → Pembaruan Database.');
        }
        $file = $this->request->getFile('logo');
        if ($file === null || ! $file->isValid() || $file->hasMoved()) {
            $msg = ($file !== null && $file->getError() === UPLOAD_ERR_INI_SIZE) ? 'Berkas melebihi batas unggah server.' : 'Pilih berkas logo terlebih dahulu.';

            return redirect()->back()->with('error', $msg);
        }

        try {
            $raw = (string) file_get_contents($file->getTempName());
            [$bin, $mime] = LogoImage::process($raw);
            if (strlen($bin) > LogoImage::MAX_BYTES) {
                throw new FileException('Ukuran logo maksimal 1 MB.', 422);
            }
        } catch (FileException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        SettingModel::set('logo_data', base64_encode($bin));
        SettingModel::set('logo_mime', $mime);
        SettingModel::set('logo_v', substr(sha1($bin), 0, 12));
        ActivityLogModel::record('settings_logo_set', $this->auth->user(), null, 'logo');

        return redirect()->to(site_url('admin/settings'))->with('success', 'Logo diperbarui.');
    }

    public function deleteLogo()
    {
        if (db_connect()->tableExists('settings')) {
            foreach (['logo_data', 'logo_mime', 'logo_v'] as $k) {
                SettingModel::delete($k);
            }
            ActivityLogModel::record('settings_logo_remove', $this->auth->user(), null, 'logo');
        }

        return redirect()->to(site_url('admin/settings'))->with('success', 'Logo dihapus.');
    }
}

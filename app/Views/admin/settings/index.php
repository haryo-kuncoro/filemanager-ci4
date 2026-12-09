<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<h1 class="h4 mb-3"><i class="bi bi-sliders me-2"></i>Pengaturan</h1>
<?= view('layouts/flash') ?>

<?php if (! $ready): ?>
    <div class="alert alert-warning">Struktur database belum diperbarui. Buka <strong>Administrasi → Pembaruan Database</strong> lalu jalankan migrasi.</div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-6">
    <div class="d-flex flex-column gap-3">
    <div>
        <div class="card"><div class="card-body">
            <h2 class="h6"><i class="bi bi-image me-1"></i>Logo aplikasi</h2>
            <p class="small text-body-secondary">Ditampilkan di atas panel login. Jika kosong, tidak ada logo yang tampil.</p>

            <div class="border rounded p-3 mb-3 text-center bg-body-tertiary">
                <?php if ($logoUrl): ?>
                    <img src="<?= esc($logoUrl, 'attr') ?>" alt="Logo saat ini" style="max-height:96px;max-width:100%">
                <?php else: ?>
                    <span class="text-body-secondary small"><i class="bi bi-image me-1"></i>Belum ada logo</span>
                <?php endif; ?>
            </div>

            <form method="post" action="<?= site_url('admin/settings/logo') ?>" enctype="multipart/form-data" class="mb-2">
                <?= csrf_field() ?>
                <label class="form-label" for="logo">Unggah logo baru</label>
                <div class="input-group">
                    <input class="form-control" type="file" id="logo" name="logo" accept="image/png,image/jpeg,image/gif,image/webp" required>
                    <button class="btn btn-primary" <?= $ready ? '' : 'disabled' ?>><i class="bi bi-upload me-1"></i>Simpan</button>
                </div>
                <div class="form-text">PNG, JPG, GIF, atau WebP, maksimal <?= (int) $maxKb ?> KB. Disarankan PNG berlatar transparan. SVG tidak didukung demi keamanan. Gambar otomatis diperkecil (maks. 600 px) bila server mendukung GD.</div>
            </form>

            <?php if ($logoUrl): ?>
                <form method="post" action="<?= site_url('admin/settings/logo/delete') ?>" onsubmit="return confirm('Hapus logo?')">
                    <?= csrf_field() ?>
                    <button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1"></i>Hapus logo</button>
                </form>
            <?php endif; ?>
        </div></div>
    </div>
    <div>
        <div class="card"><div class="card-body">
            <h2 class="h6"><i class="bi bi-person-lock me-1"></i>Keamanan login</h2>
            <form method="post" action="<?= site_url('admin/settings/login') ?>">
                <?= csrf_field() ?>
                <div class="form-check form-switch mb-1">
                    <input class="form-check-input" type="checkbox" role="switch" id="captcha_enabled" name="captcha_enabled" value="1" <?= $captcha ? 'checked' : '' ?>>
                    <label class="form-check-label" for="captcha_enabled">Wajibkan ceklis "Saya bukan robot" di halaman login</label>
                </div>
                <div class="form-text mb-3">Pencegah bot sederhana tanpa layanan eksternal (token sekali pakai + kolom jebakan). Pembatasan percobaan login tetap berlaku. Butuh JavaScript aktif di browser pengguna.</div>
                <button class="btn btn-primary btn-sm" <?= $ready ? '' : 'disabled' ?>><i class="bi bi-save me-1"></i>Simpan</button>
            </form>
        </div></div>
    </div>

    </div>
    </div>

    <div class="col-lg-6">
        <div class="card"><div class="card-body">
            <h2 class="h6"><i class="bi bi-shield-check me-1"></i>Antivirus unggahan</h2>
            <p class="small text-body-secondary">Setiap berkas dipindai setelah selesai diunggah dan <strong>sebelum</strong> disimpan. Berkas yang terdeteksi ditolak dan ditandai merah di panel unggah (unggahan banyak berkas tetap berjalan; hanya berkas bermasalah yang diblokir).</p>

            <form method="post" action="<?= site_url('admin/settings/antivirus') ?>" id="avForm">
                <?= csrf_field() ?>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="av_enabled" name="av_enabled" value="1" <?= $av['enabled'] ? 'checked' : '' ?>>
                    <label class="form-check-label" for="av_enabled">Aktifkan pemindaian virus saat unggah</label>
                </div>

                <label class="form-label" for="av_mode">Mesin pemindai</label>
                <select class="form-select mb-1" id="av_mode" name="av_mode">
                    <option value="auto" <?= $av['mode'] === 'auto' ? 'selected' : '' ?>>Otomatis — ClamAV bila tersedia, jika tidak memakai heuristik</option>
                    <option value="clamav" <?= $av['mode'] === 'clamav' ? 'selected' : '' ?>>ClamAV (beralih ke heuristik bila tidak tersedia)</option>
                    <option value="heuristic" <?= $av['mode'] === 'heuristic' ? 'selected' : '' ?>>Heuristik saja (tanpa ClamAV)</option>
                </select>
                <div class="form-text mb-3">Pada mode mana pun, bila ClamAV tidak dapat dihubungi pemindaian otomatis beralih ke heuristik sehingga unggahan tidak terhenti.</div>

                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="av_always_heuristic" name="av_always_heuristic" value="1" <?= $av['always_heuristic'] ? 'checked' : '' ?>>
                    <label class="form-check-label" for="av_always_heuristic">Selalu jalankan heuristik juga setelah ClamAV (disarankan)</label>
                    <div class="form-text">Lapisan kedua bila ClamAV bersih, mis. database ClamAV tidak lengkap. Hanya menambah pendeteksian.</div>
                </div>

                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="form-label" for="av_clamd">Alamat clamd (opsional)</label>
                        <input class="form-control" id="av_clamd" name="av_clamd" value="<?= esc($av['clamd'], 'attr') ?>" placeholder="127.0.0.1:3310 atau /var/run/clamav/clamd.ctl" maxlength="200" autocomplete="off">
                        <div class="form-text">Kosong = deteksi otomatis lokasi umum.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="av_clamscan">Path biner ClamAV (opsional)</label>
                        <input class="form-control" id="av_clamscan" name="av_clamscan" value="<?= esc($av['clamscan'], 'attr') ?>" placeholder="/usr/bin/clamscan" maxlength="200" autocomplete="off">
                        <div class="form-text">Kosong = deteksi otomatis.</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label" for="av_timeout">Batas waktu (dtk)</label>
                        <input class="form-control" type="number" min="5" max="300" id="av_timeout" name="av_timeout" value="<?= (int) $av['timeout'] ?>">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label" for="av_max_mb">Ukuran maks. (MB)</label>
                        <input class="form-control" type="number" min="1" max="4096" id="av_max_mb" name="av_max_mb" value="<?= (int) $av['max_mb'] ?>">
                    </div>
                </div>
                <div class="form-text mb-3">Berkas yang lebih besar dari batas ukuran tidak dipindai.</div>

                <div class="d-flex flex-wrap gap-2">
                    <button class="btn btn-primary" <?= $ready ? '' : 'disabled' ?>><i class="bi bi-save me-1"></i>Simpan pengaturan</button>
                    <button class="btn btn-outline-secondary" type="button" id="avTest"><i class="bi bi-activity me-1"></i>Uji ClamAV</button>
                </div>
            </form>

            <div id="avResult" class="mt-3" hidden></div>

            <hr>
            <h3 class="h6 mb-2">Kemampuan server</h3>
            <ul class="small mb-2">
                <li>Koneksi socket (clamd): <?= $avFns['socket'] ? '<span class="text-success">tersedia</span>' : '<span class="text-danger">dinonaktifkan</span>' ?></li>
                <li>Menjalankan biner (proc_open): <?= $avFns['exec'] ? '<span class="text-success">tersedia</span>' : '<span class="text-warning">dinonaktifkan hosting</span>' ?></li>
                <li>Pembaca ZIP (untuk heuristik arsip): <?= $avFns['zip'] ? '<span class="text-success">tersedia</span>' : '<span class="text-warning">tidak ada</span>' ?></li>
            </ul>
            <details class="small text-body-secondary">
                <summary>Tentang heuristik</summary>
                <p class="mt-2 mb-1">Heuristik adalah pemindai berbasis pola bawaan aplikasi, <strong>bukan pengganti antivirus sungguhan</strong>. Ia mendeteksi: berkas uji EICAR, webshell/kode PHP tersembunyi, executable yang menyamar sebagai dokumen/gambar, skrip berbahaya (PowerShell terenkode, dropper), PDF aktif, makro tersembunyi pada docx/xlsx/pptx, SVG berskrip, arsip berisi executable berekstensi ganda, serta bom ZIP.</p>
                <p class="mb-0">Pada hosting bersama biasanya ClamAV tidak terpasang; pasang di VPS (<code>apt install clamav-daemon</code>) lalu arahkan alamat clamd di atas.</p>
            </details>
        </div></div>
    </div>
</div>
<script>
(function () {
    const btn = document.getElementById('avTest'), box = document.getElementById('avResult'), form = document.getElementById('avForm');
    if (!btn) return;
    const mk = (cls, html) => { box.hidden = false; box.className = 'mt-3 alert alert-' + cls + ' small mb-0'; box.innerHTML = html; };
    const esc = (t) => String(t == null ? '' : t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    btn.addEventListener('click', async () => {
        btn.disabled = true; mk('secondary', 'Menguji koneksi ClamAV…');
        try {
            const tokenInput = form.querySelector('input[type=hidden][name^="csrf"]');
            const fd = new FormData(); fd.append(tokenInput.name, tokenInput.value);
            const r = await fetch(<?= json_encode(site_url('admin/settings/antivirus/test')) ?>, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const d = await r.json();
            if (d.csrf) tokenInput.value = d.csrf;
            if (!r.ok || !d.ok) { mk('danger', esc(d.message || 'Uji gagal (HTTP ' + r.status + ').')); return; }
            const c = d.clamav;
            let html;
            if (c.available) {
                html = '<strong><i class="bi bi-check-circle me-1"></i>ClamAV tersedia</strong> — ' + esc(c.version) + '<br>Lewat ' + (c.via === 'socket' ? 'socket clamd' : 'biner') + ': <code>' + esc(c.endpoint) + '</code>';
            } else {
                html = '<strong><i class="bi bi-exclamation-triangle me-1"></i>ClamAV tidak tersedia</strong> — ' + esc(c.error) + '.<br>Pemindaian otomatis beralih ke <strong>heuristik</strong>.<br><span class="text-body-secondary">Dicoba: ' + c.tried.map(esc).join(', ') + '</span>';
            }
            const eng = d.engine === 'heuristic' ? 'heuristik' : 'ClamAV';
            if (!d.enabled) html += '<hr class="my-2"><strong class="text-danger">Pemindaian virus sedang DIMATIKAN</strong> — aktifkan lalu simpan.';
            if (!d.hook) html += '<hr class="my-2"><strong class="text-danger">Berkas FileService.php di server belum diperbarui</strong> — unggahan tidak dipindai. Timpa dengan versi terbaru.';
            html += '<hr class="my-2">Uji PDF berisi JavaScript: <strong>' + (d.pdfjs ? 'terdeteksi' : 'TIDAK terdeteksi') + '</strong>.<br>Uji deteksi EICAR: <strong>' + esc(d.eicar) + '</strong> memakai ' + eng + ' (mode: ' + esc(d.mode) + (d.fallback ? ', cadangan' : '') + '). Berkas bersih: ' + (d.clean_ok ? 'lolos' : '<strong>salah terdeteksi</strong>') + '.';
            mk(c.available ? 'success' : 'warning', html);
        } catch (e) { mk('danger', 'Tidak dapat menghubungi server.'); }
        finally { btn.disabled = false; }
    });
})();
</script>
<?= $this->endSection() ?>

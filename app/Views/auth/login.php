<?= $this->extend('layouts/public') ?>
<?= $this->section('content') ?>
<?php
$cfg  = config('Filemanager');
$feat = [
    ['bi-shield-lock-fill', 'Tersimpan aman', 'Semua berkas disimpan di luar folder web dengan nama acak, tidak pernah bisa diakses langsung lewat URL.'],
    ['bi-people-fill', 'Akses sesuai peran', 'Hak akses diatur per peran: siapa boleh melihat, mengunggah, mengubah, menghapus, dan membagikan.'],
    ['bi-link-45deg', 'Bagikan lewat tautan', 'Kirim berkas atau folder ke siapa saja lewat tautan, lengkap dengan kata sandi dan masa berlaku.'],
    ['bi-eye-slash-fill', 'Pribadi atau bersama', 'Tandai folder dan berkas sebagai pribadi, atau kunci agar tidak berubah tanpa sengaja.'],
    ['bi-cloud-arrow-up-fill', 'Unggah berkas besar', 'Unggahan dipecah otomatis, nyaman untuk berkas besar dan koneksi yang kurang stabil.'],
    ['bi-arrow-counterclockwise', 'Sampah & pemulihan', 'Berkas yang terhapus bisa dikembalikan, dan seluruh data dapat dicadangkan oleh administrator.'],
];
?>
<div class="lp">
    <div class="container lp-inner">
        <div class="row align-items-center g-5 py-4">

            <!-- Kolom penjelasan (landing) -->
            <div class="col-lg-7 order-2 order-lg-1">
                <div class="lp-brand d-flex align-items-center gap-2 mb-4">
                    <i class="bi bi-hdd-network-fill"></i>
                    <span><?= esc($cfg->appName) ?></span>
                </div>
                <h1 class="lp-title">Semua berkas Anda, <span class="lp-accent">rapi dan aman</span> di satu tempat.</h1>
                <p class="lp-lead">
                    Kelola folder dan berkas lewat browser seperti di komputer sendiri, bagikan dengan tautan,
                    dan atur siapa yang boleh mengakses apa.
                </p>

                <div class="row g-3 mt-2">
                    <?php foreach ($feat as [$icon, $head, $text]) : ?>
                        <div class="col-sm-6">
                            <div class="lp-feat d-flex gap-3">
                                <span class="lp-ico"><i class="bi <?= esc($icon, 'attr') ?>"></i></span>
                                <div>
                                    <div class="fw-semibold"><?= esc($head) ?></div>
                                    <div class="small text-body-secondary"><?= esc($text) ?></div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <p class="small text-body-secondary mt-4 mb-0 d-none d-lg-block">
                    <i class="bi bi-info-circle me-1"></i>
                    Punya tautan berbagi? Buka langsung tautannya, tidak perlu masuk.
                </p>
            </div>

            <!-- Kolom masuk -->
            <div class="col-lg-5 order-1 order-lg-2">
                <?php $logo = \App\Models\SettingModel::logoUrl(); ?>
                <?php if ($logo): ?>
                    <div class="text-center mb-3"><img src="<?= esc($logo, 'attr') ?>" alt="<?= esc($cfg->appName, 'attr') ?>" class="lp-logo"></div>
                <?php endif; ?>
                <div class="card shadow lp-card">
                    <div class="card-body p-4 p-md-5">
                        <h2 class="h4 mb-1">Masuk</h2>
                        <p class="text-body-secondary small mb-4">Gunakan akun yang diberikan administrator.</p>
                        <?= view('layouts/flash') ?>
                        <form action="<?= site_url('login') ?>" method="post" autocomplete="on">
                            <?= csrf_field() ?>
                            <div class="mb-3">
                                <label class="form-label" for="username">Username</label>
                                <div class="input-group input-group-lg">
                                    <span class="input-group-text"><i class="bi bi-person"></i></span>
                                    <input type="text" class="form-control" id="username" name="username" value="<?= esc(old('username')) ?>" required autofocus autocomplete="username">
                                </div>
                            </div>
                            <div class="mb-4">
                                <label class="form-label" for="password">Kata sandi</label>
                                <div class="input-group input-group-lg">
                                    <span class="input-group-text"><i class="bi bi-lock"></i></span>
                                    <input type="password" class="form-control" id="password" name="password" required autocomplete="current-password">
                                </div>
                            </div>
                            <?php if (\App\Libraries\LoginCaptcha::enabled()): ?>
                                <div class="mb-4">
                                    <div class="lp-captcha" id="capBox">
                                        <button type="button" class="lp-cap-check" id="capBtn" role="checkbox" aria-checked="false" aria-labelledby="capLabel">
                                            <span class="spinner-border spinner-border-sm" id="capSpin" hidden></span>
                                            <i class="bi bi-check-lg" id="capTick" hidden></i>
                                        </button>
                                        <span id="capLabel" class="lp-cap-label">Saya bukan robot</span>
                                        <i class="bi bi-shield-check ms-auto text-body-secondary" aria-hidden="true"></i>
                                    </div>
                                    <input type="hidden" name="captcha_token" id="capToken" value="">
                                    <div style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden" aria-hidden="true">
                                        <label>Jangan diisi <input type="text" name="website" tabindex="-1" autocomplete="off" value=""></label>
                                    </div>
                                    <noscript><div class="form-text text-danger">Aktifkan JavaScript untuk menyelesaikan verifikasi.</div></noscript>
                                </div>
                            <?php endif; ?>
                            <button class="btn btn-primary btn-lg w-100" type="submit" id="loginBtn"><i class="bi bi-box-arrow-in-right me-1"></i> Masuk</button>
                        </form>
                        <hr class="my-4">
                        <p class="small text-body-secondary mb-0 text-center">
                            Lupa kata sandi? Hubungi administrator Anda.
                        </p>
                    </div>
                </div>
            </div>

        </div>
    </div>
    <footer class="lp-foot text-center small text-body-secondary py-3">
        &copy; <?= date('Y') ?> <?= esc($cfg->appName) ?>
    </footer>
</div>
<script>
(function () {
    const btn = document.getElementById('capBtn'); if (!btn) return;
    const form = btn.closest('form'), tok = document.getElementById('capToken'), spin = document.getElementById('capSpin'),
          tick = document.getElementById('capTick'), box = document.getElementById('capBox'), label = document.getElementById('capLabel');
    let busy = false;
    function reset() { tok.value = ''; btn.setAttribute('aria-checked', 'false'); box.classList.remove('ok', 'err'); tick.hidden = true; label.textContent = 'Saya bukan robot'; }
    async function verify() {
        if (busy || btn.getAttribute('aria-checked') === 'true') return;
        busy = true; spin.hidden = false; box.classList.remove('err'); label.textContent = 'Memverifikasi…';
        try {
            const csrf = form.querySelector('input[type=hidden][name^="csrf"]');
            const fd = new FormData(); fd.append(csrf.name, csrf.value);
            const r = await fetch(<?= json_encode(site_url('login/captcha')) ?>, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const d = await r.json();
            if (!r.ok || !d.ok) throw new Error('x');
            if (d.csrf) csrf.value = d.csrf;
            await new Promise((res) => setTimeout(res, 1100)); // jeda minimal agar token sah
            tok.value = d.token; btn.setAttribute('aria-checked', 'true'); box.classList.add('ok'); tick.hidden = false; label.textContent = 'Terverifikasi';
        } catch (e) { box.classList.add('err'); label.textContent = 'Gagal memverifikasi, coba lagi'; }
        finally { spin.hidden = true; busy = false; }
    }
    btn.addEventListener('click', verify);
    box.addEventListener('click', (e) => { if (e.target !== btn && !btn.contains(e.target)) verify(); });
    form.addEventListener('submit', (e) => {
        if (!tok.value) { e.preventDefault(); label.textContent = 'Centang dahulu: Saya bukan robot'; box.classList.add('err'); }
    });
    window.addEventListener('pageshow', (e) => { if (e.persisted) reset(); });
})();
</script>
<?= $this->endSection() ?>

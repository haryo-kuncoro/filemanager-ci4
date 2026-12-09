<?php

namespace App\Libraries;

use App\Models\SettingModel;

/**
 * Ceklis "Saya bukan robot" di halaman login — tanpa layanan eksternal (cocok untuk hosting bersama).
 *
 * Cara kerja: saat ceklis diklik, browser meminta token acak ke server (disimpan di sesi). Token harus
 * dikirim bersama formulir, hanya berlaku sekali, minimal MIN_AGE detik setelah dikeluarkan dan
 * maksimal MAX_AGE detik. Ditambah kolom jebakan (honeypot) tersembunyi. Ini pencegah bot sederhana,
 * bukan pengganti captcha berbasis tantangan; pembatasan percobaan login tetap berlaku.
 */
class LoginCaptcha
{
    private const KEY     = 'login_captcha';
    private const MIN_AGE = 1;
    private const MAX_AGE = 900;

    public static function enabled(): bool
    {
        return SettingModel::get('captcha_enabled', '1') === '1';
    }

    public static function issue(): string
    {
        $nonce = bin2hex(random_bytes(20));
        session()->set(self::KEY, ['n' => $nonce, 't' => time()]);

        return $nonce;
    }

    /** Periksa & habiskan token. Mengembalikan pesan galat, atau null bila lolos. */
    public static function verify(?string $token, ?string $honeypot): ?string
    {
        $saved = session()->get(self::KEY);
        session()->remove(self::KEY); // sekali pakai
        if ((string) $honeypot !== '') {
            return 'Verifikasi gagal. Muat ulang halaman lalu coba lagi.';
        }
        if (! is_array($saved) || (string) $token === '' || ! hash_equals((string) $saved['n'], (string) $token)) {
            return 'Centang "Saya bukan robot" terlebih dahulu.';
        }
        $age = time() - (int) $saved['t'];
        if ($age < self::MIN_AGE) {
            return 'Verifikasi terlalu cepat. Coba lagi.';
        }
        if ($age > self::MAX_AGE) {
            return 'Verifikasi kedaluwarsa. Centang kembali "Saya bukan robot".';
        }

        return null;
    }
}

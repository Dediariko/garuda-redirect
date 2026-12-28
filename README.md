# Garuda Redirect

Plugin WordPress ringan untuk mengelola redirect URL lama ke URL baru dari
**wp-admin > Perkakas > Garuda Redirect**. Manusia cukup isi URL lama dan
tujuan — tanpa mengedit tema, tanpa .htaccess.

## Cara pakai

1. Pasang zip dari halaman Releases repo ini lewat
   **Plugin > Tambah Plugin > Unggah Plugin**, lalu aktifkan.
2. Buka **Perkakas > Garuda Redirect**.
3. Isi URL lama dan tujuan sebagai path lengkap seperti di browser,
   contoh `/blog/slug-lama/` → `/blog/slug-baru/`, pilih 301 untuk pindah
   permanen, lalu **Tambah redirect**.
4. Daftar redirect bisa diubah, dinonaktifkan, dihapus, diekspor dan
   diimpor sebagai CSV (`source,target,code,title`).

Query string pada URL lama diabaikan (slug lama dengan `?utm=...` tetap
diredirect). Klik tiap redirect dihitung.

## Otomasi

REST API khusus admin: `GET/POST /wp-json/garuda-redirect/v1/rules`
dengan parameter `source`, `target`, `code`, `title`.

## Rilis

Push ke `main` dengan versi baru di header plugin membuat GitHub Release
`v<versi>` berisi zip siap pasang `garuda-redirect-<versi>.zip` secara
otomatis lewat GitHub Actions.

Lisensi GPL-2.0-or-later.

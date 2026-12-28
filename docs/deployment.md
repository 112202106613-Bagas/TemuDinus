# TemuDinus di Vercel

Gunakan fork Bagas, branch produksi `deployment`. Branch `main` mengikuti Mesakh. Workflow sinkronisasi berhenti bila ada konflik. Periksa khususnya perubahan pada form laporan, routes, controller, seeder, dan dependensi. Perubahan yang lolos merge Git masih dapat mengubah perilaku aplikasi.

## Pemeriksaan keamanan

Laravel 11.57.2 masih memiliki 35 temuan audit (3 tinggi, 28 sedang, 4 rendah). Validasi input, pembatasan request dan header tambahan hanya mengurangi paparan sebagian jalur. Evaluasi Laravel 12.78.0 atau patch lebih baru yang didukung, periksa perubahan pada composer.json dan composer.lock dari upstream, lalu jalankan composer audit --locked dan seluruh tes sebelum publikasi. Jangan menyembunyikan hasil audit dengan pengecualian.

## Sebelum publikasi

- Selesaikan temuan `composer audit --locked` dan uji ulang dengan versi Laravel yang masih didukung. Lockfile berasal dari instalasi lokal Laravel 11.57.2.
- Gunakan preset Other, root `./`, dan pengaturan build dari `vercel.json`. Pastikan Vercel menandai `deployment` sebagai Production Branch. Jangan memasukkan rahasia produksi ke Preview atau variabel berawalan VITE_.
- Build menjalankan npm ci dan Vite. Hanya aset statis yang disalin ke dist. Runtime komunitas vercel-php 0.8.0 memasang paket Composer untuk PHP 8.4. Periksa log build dan keberadaan manifest Vite pada pengujian pertama.
- Konfigurasikan variabel berikut pada Production. Isikan nilai kosong secara privat. Gunakan APP_KEY acak yang stabil dan berbeda dari lokal. Jalankan `php artisan key:generate --show` hanya di terminal pribadi. Biarkan APP_URL tidak disetel bila variabel sistem Vercel aktif. Entrypoint membentuk URL HTTPS dari VERCEL_PROJECT_PRODUCTION_URL atau VERCEL_URL. Untuk domain khusus, tetapkan APP_URL ke alamat HTTPS aktual tanpa garis miring di akhir.

File lokal .env.vercel memuat rahasia dan tidak boleh disalin ke repository. Perbarui kredensial yang telah dibagikan sebelum memasukkannya ke Production. Jangan berikan rahasia produksi ke preview atau build yang belum ditinjau. Tinjau perubahan upstream karena branch deployment juga menerima perubahan otomatis.

Region fungsi lhr1 (London) dipilih agar dekat dengan MySQL di Portsmouth. Verifikasi region aktual, latensi dan jumlah koneksi aktif setelah deploy. Kueri statistik admin dan riwayat digabung menjadi satu agregasi per halaman. Seluruh unggahan gambar di Vercel melewati Cloudinary. Entrypoint menerima formulir dan menolak body JSON atau payload lebih dari 64 KiB berdasarkan Content-Length.

```dotenv
APP_NAME=TemuDinus
APP_ENV=production
APP_DEBUG=false
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id
APP_FALLBACK_LOCALE=en
APP_KEY=
DB_CONNECTION=mysql
DB_SSL_REQUIRED=true
DB_HOST=
DB_PORT=
DB_DATABASE=
DB_USERNAME=
DB_PASSWORD=
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_ENCRYPT=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
CACHE_STORE=database
QUEUE_CONNECTION=sync
LOG_CHANNEL=stderr
LOG_LEVEL=warning
CLOUDINARY_ENABLED=true
CLOUDINARY_CLOUD_NAME=
CLOUDINARY_API_KEY=
CLOUDINARY_API_SECRET=
CLOUDINARY_UPLOAD_PRESET=temudinus_signed
```

## MySQL Filess.io

Gunakan nama database lengkap, port dan akun dari Credentials Filess.io. Biarkan DB_URL kosong jika menggunakan kolom terpisah. Pastikan koneksi mendukung TLS dan verifikasi CA sesuai pengaturan penyedia (MYSQL_ATTR_SSL_CA jika diperlukan). Verifikasi dengan `SHOW SESSION STATUS LIKE 'Ssl_cipher'` pada koneksi target. Jangan mengirim data pribadi melalui koneksi tanpa enkripsi.

Dari komputer tepercaya gunakan konfigurasi khusus produksi di `.env.filess` yang diabaikan Git. Isi APP_ENV=production dan variabel di atas. Pastikan tidak ada cache konfigurasi atau variabel shell yang menimpa target. Periksa target dan cadangkan database sebelum migrasi. Jalankan satu kali di luar proses build.

```sh
php artisan migrate:status --env=filess
php artisan migrate --env=filess --force
php artisan db:seed --env=filess --force
```

Database baru belum memiliki tabel migrations saat pemeriksaan pertama. Jangan gunakan migrate:fresh, rollback massal atau PHPUnit pada Filess.io. Seeder produksi hanya mengisi kategori dan lokasi. Untuk admin pertama, daftarkan akun yang dikuasai pengelola, verifikasi kepemilikannya dan tetapkan peran admin melalui akses database tepercaya. Jangan gunakan akun demo.

Cek indeks FULLTEXT pada tabel laporan, uji pencarian awalan dan login. Pantau ukuran tabel, indeks, cache dan sessions pada kuota 10 MB. Periksa backup di panel Filess.io dan uji pemulihan ke database terpisah.

## Foto Cloudinary

Buat upload preset **Signed** bernama `temudinus_signed` pada environment dengan dynamic folders. Pilih format JPG/JPEG/PNG dan folder temudinus. Batas 5.242.880 byte diperiksa oleh JavaScript dan oleh Laravel melalui Admin API sesudah unggah. Preset yang tersedia tidak menyediakan batas ukuran, sehingga unggahan yang ditolak aplikasi masih bisa memakan kuota. Jangan aktifkan overwrite, konversi otomatis atau penggantian public ID. Laravel menetapkan asset_folder temudinus, public ID acak, dan menandatangani unggahan khusus mahasiswa. Browser mengirim foto langsung ke Cloudinary. Server memeriksa metadata tiap foto melalui Admin API sebelum menyimpan referensi. Periksa kuota Admin API. Foto dengan URL delivery standar bisa dibuka oleh siapa pun yang memiliki URL. Hindari data pribadi. Penghapusan laporan hanya mengubah status. Tinjau foto yatim dari form batal atau gagal dan kebijakan retensi sebelum publikasi.

## Verifikasi

Jalankan tes lokal dengan SQLite in-memory, APP_KEY sementara dan CLOUDINARY_ENABLED=false. Gunakan npm run build lalu node scripts/static.mjs. Di Vercel cek /up, /masuk, login lintas request, aset CSS/JS, pencarian, unggah tiga foto, dan URL foto. Pastikan /.env dan /composer.json tidak terekspos. Untuk lokal gunakan public/index.php, penyimpanan public dan php artisan storage:link sebagaimana README.

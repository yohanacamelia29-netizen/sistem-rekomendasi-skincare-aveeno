# AVEENO SKINCARE AI — AI Skincare Match & Routine Advisor

Aplikasi web fungsional (mobile-first, 8 tampilan sesuai mockup) yang membantu pengguna menganalisis kulit dari foto, memahami profil kulitnya, mendapatkan rekomendasi dari **15 produk Aveeno**, menyusun rutinitas pagi/siang/malam, dan memeriksa kompatibilitas kandungan antarproduk.

Aplikasi **bukan prototype statis**: akun, kamera, analisis gambar, rekomendasi, rutinitas, riwayat, dan pemeriksaan kompatibilitas benar-benar berjalan di atas backend PHP + database SQLite.

---

## 1. Cara menjalankan

**Kebutuhan:** PHP 7.3+ dengan ekstensi `pdo_sqlite`, `gd`, `curl`, `openssl`, `mbstring` (standar XAMPP). Tidak perlu Node.js, Composer, atau build step.

### Cara termudah (Windows / XAMPP)
1. Klik dua kali **`start.bat`** (atau jalankan `start.ps1` di PowerShell).
2. Browser akan membuka `http://127.0.0.1:8000`.
3. Daftar akun baru melalui **Create Account**, lalu mulai dari dashboard.

Atau jalankan manual dari folder proyek:

```powershell
php -S 127.0.0.1:8000 -t public
```

Lalu buka `http://127.0.0.1:8000`.

> Kamera browser hanya diizinkan pada **localhost / 127.0.0.1 atau HTTPS**. Jika kamera tidak tersedia/ditolak, halaman Skin Analysis menyediakan tombol **Try Camera Again** dan **Upload a photo** sebagai alternatif.
>
> **Penting untuk kamera:** panel *preview* di dalam aplikasi (in-app browser) memblokir izin kamera. Untuk memakai kamera scan wajah, buka aplikasi di **Google Chrome** pada `http://127.0.0.1:8000` (script `start.bat` / `start.ps1` otomatis memilih Chrome jika terpasang), login, masuk ke **Skin Analysis**, lalu klik **Allow / Izinkan** saat Chrome meminta izin kamera. Jika izin pernah ditolak, klik ikon setelan situs di kiri address bar → **Camera → Allow** → muat ulang, lalu tekan **Coba Kamera Lagi**.

Database SQLite dan folder upload dibuat otomatis di `storage/` saat pertama kali dijalankan.

---

## 2. 8 Tampilan (sesuai mockup)

| # | Tampilan | Isi & fungsi utama |
|---|----------|--------------------|
| 1 | **Splash / Login / Register** | Logo Aveeno, tagline, ilustrasi oat & silk SVG, tombol Log In / Create Account, pilihan Google/Apple/email, "Healthy Skin, Happier You." Login, registrasi, validasi, sesi aman. |
| 2 | **Dashboard / Home** | Logo, notifikasi, "Hello, Beautiful!", foto model, card **Start Your Skin Analysis**, Quick Access (Product Matcher, Ingredient Checker, Routine Builder, Skin Tips), bottom nav. |
| 3 | **Skin Analysis** | Latar hijau gelap, frame pemindai wajah, kamera live (`getUserMedia`), tombol capture, konfirmasi jenis kulit/sensitivitas/concerns, animasi analisis 3 tahap, lalu diarahkan ke hasil. |
| 4 | **Skin Analysis Result** | Skin Health Score dinamis (SVG ring), Your Skin Type, Key Concerns, Skin Insights, tombol View Personalized Recommendation. |
| 5 | **Personalized Recommendations** | Hanya produk yang cocok dengan profil, filter All/Cleanser/Moisturizer/Serum, badge Best Match, View Details (alasan match, kandungan + fungsi, jadwal, peringatan). Footer membuka **katalog lengkap 15 produk** di tampilan yang sama. |
| 6 | **Daily Routine** | Tab Morning & Night, timeline bernomor dengan foto produk, kandungan utama & alasan, pengingat reapply sunscreen siang di dalam tab Morning + catatan Protect, Pro Tip, **Save My Routine**. |
| 7 | **Ingredient Compatibility** | Dua produk + tanda plus, status **Compatible / Use With Caution / Not Recommended**, daftar alasan "Why?", tombol **Try Another Combination** (bisa menambah produk ketiga opsional). |
| 8 | **Closing / Explore Products** | Logo, hati, "Your Skin Journey Starts Here", kalimat penutup, tombol **Explore More Products** yang membuka katalog 15 produk. Tampil otomatis setelah rutinitas disimpan. |

Tidak ada halaman tambahan di luar 8 tampilan di atas. Semua fitur tambahan (profil, riwayat, tips, notifikasi, detail produk, pemilih kombinasi) berupa **sheet/modal di dalam tampilan yang sudah ada**.

---

## 3. Sistem AI yang bekerja

### a. Analisis foto (Vision AI)
- Foto diambil dari kamera (di-crop & di-mirror di canvas) atau diunggah, lalu dikirim ke server.
- **Engine lokal (`Local Vision AI v1`)** mengukur piksel kulit di area wajah:
  - kemerahan relatif (dinormalisasi terhadap kecerahan),
  - ketidakrataan tone (dispersi grid 6×6),
  - tekstur permukaan (gradien tepi),
  - kilap/minyak (persentase highlight),
  - kualitas foto (terlalu gelap/terang/kurang detail/wajah tidak di tengah) → memengaruhi *confidence* dan catatan kualitas.
- **Jenis kulit dan sensitivitas tidak ditebak dari foto** — selalu dikonfirmasi lewat pertanyaan pengguna.
- Skor kesehatan kulit dihitung aditif & transparan: `98 − penalti metrik foto − penalti profil − penalti kekhawatiran` (dibatasi 42–97), sehingga **tidak pernah statis 92%**.
- Hasil berisi catatan kosmetik, **bukan diagnosis medis**; disclaimer ditampilkan di UI.
- **Integrasi model eksternal (opsional):** semua endpoint OpenAI-compatible yang mendukung vision dapat dipakai. Buat `storage/ai_config.json`:

```json
{
  "api_key": "sk-...",
  "base_url": "https://api.openai.com/v1",
  "model": "gpt-4o-mini"
}
```

atau set environment variable `AVEENO_AI_API_KEY`, `AVEENO_AI_BASE_URL`, `AVEENO_AI_MODEL` sebelum server dijalankan. Bila aktif, estimasi visual model digabung 40% dengan pengukuran lokal 60%, dan ringkasan bahasa dibuat oleh model (dengan filter agar tidak memberi diagnosis). Bila tidak ada kunci/gagal, aplikasi otomatis memakai engine lokal. Foto **hanya** dikirim ke penyedia eksternal bila Anda mengaktifkannya sendiri.

### b. Product Matcher
`RecommendationEngine` menilai 15 produk berdasarkan:
- kecocokan jenis kulit (matriks `skin_fit` per produk),
- kecocokan concerns pengguna + concerns yang terlihat di foto,
- tingkat sensitivitas (bahan aktif/eksfolian diberi penalti berat; produk lembut diberi bonus),
- alergi yang dilaporkan (pencocokan kata kunci: salicylic acid/BHA, vitamin C, niacinamide, UV filters, soy, oat, feverfew, dimethicone, glycerin) → produk yang bentrok **tidak direkomendasikan**,
- riwayat iritasi,
- peran rutinitas (cleanser, serum, eye gel, pelembap pagi/malam, SPF, scrub).

Hanya peran yang relevan yang dipilih (biasanya 4–8 produk dari 15), masing-masing dengan alasan dan peringatan.

### c. Daily Routine
`RoutineEngine` menyusun:
- **Morning:** Cleanser → Treat (serum) → Eye Care (jika perlu) → Moisturize → Protect (SPF 30/60).
- **Night:** Cleanse (memakai cleanser salicylic acid bila direkomendasikan) → Treat → Eye Care → Moisturize (night moisturizer) → Exfoliate (hanya jika sesuai & 1–2× seminggu).
- **Siang:** pengingat reapply SPF ada di catatan langkah Protect, kartu "Sun Reapply" pada tab Morning, dan footer rutinitas — tanpa tab/halaman baru.

### d. Ingredient Compatibility
`CompatibilityEngine` memeriksa semua pasangan produk (2 atau 3 produk) menggunakan aturan berbasis kandungan nyata:
- scrub fisik + salicylic acid → **Not Recommended** (eksfoliasi ganda),
- scrub + serum vitamin C/age renewal → caution, atau Not Recommended jika sensitivitas tinggi,
- salicylic acid + vitamin C → caution/Not Recommended (tergantung sensitivitas),
- dua serum leave-on → caution/Not Recommended,
- dua cleanser / dua sunscreen → caution (redundan),
- eye gel + eksfolian → caution,
- alergi yang dilaporkan selalu menjadi veto Not Recommended.

Tidak ada status "Compatible" otomatis hanya karena merek sama; setiap alasan dapat dilacak ke kandungan/profil.

### e. Bahasa / Language (tersimpan di Profil)
- Bagian **Bahasa** merupakan bagian tersendiri di halaman Profil (terpisah dari form Profil Kulit), ditempatkan di bawah **Privasi & Data** dan di atas tombol **Keluar / Hapus Akun & Data**. Pilihan: **English, Bahasa Indonesia, Español, Français**, lalu tekan **Simpan**.
- Pilihan disimpan di kolom `profiles.language` pada database, sehingga tetap aktif setelah reload maupun login berikutnya.
- Setelah bahasa disimpan, seluruh antarmuka, hasil analisis (insight, concerns, skor), alasan rekomendasi, rutinitas, catatan kompatibilitas, serta deskripsi/fungsi kandungan produk langsung diperbarui ke bahasa yang dipilih. Rutinitas yang sudah disimpan tetap tersimpan dan ditulis ulang dalam bahasa baru. Mengubah bahasa tidak mengubah data Profil Kulit.
- Nama resmi produk dan nama bahan (INCI) tetap ditampilkan dalam bahasa Inggris; layar login sebelum masuk menggunakan bahasa default Inggris.

---

## 4. Katalog 15 produk & foto

Semua 15 produk tersedia di database dan katalog (`Recommendations → See all 15 Aveeno products`, atau dari Closing → Explore More Products). Produk yang ditampilkan di Personalized Recommendations hanyalah yang lolos matching.

- **Calm + Restore:** Nourishing Oat Cleanser, Triple Oat Serum, Oat Gel Moisturizer, Redness Relief Moisturizing Cream, Age Renewal Serum, Age Renewal Eye Gel.
- **Positively Radiant:** Brightening Facial Cleanser, Clear Complexion Foaming Facial Cleanser, Vitamin C Serum, Brightening & Exfoliating Scrub, Daily Face Moisturizer SPF 30, Moisturizing Night Face Cream.
- **Daily Moisturizing:** Facial Cleanser Soothing Oat, Face Lotion for Dry Skin.
- **Protect + Hydrate:** Face Sunscreen SPF 60.

**Foto produk:** diambil dari halaman produk resmi Aveeno US (contentful CDN) dan disimpan lokal di `public/assets/products/` — tidak ada kemasan yang dibuat dengan AI dan tidak ada foto yang dipasangkan ke produk yang salah. URL sumber tersimpan di kolom `image_source_url` dan ditautkan di detail produk.

**Catatan data:** komposisi mengikuti data referensi yang diberikan. Kolom `data_verified` sengaja `0` dan UI menampilkan keterangan bahwa data perlu diverifikasi terhadap kemasan/versi negara setempat. **Tidak semua 15 produk tersedia di Indonesia.** Produk Age Renewal tidak mengandung retinol menurut komposisi referensi.

---

## 5. Database & privasi

File: `storage/aveeno.sqlite` (SQLite, dibuat otomatis).

Tabel: `users`, `profiles`, `products`, `analyses`, `recommendations`, `routines`, `compatibility_checks`, `meta`.

- Password di-hash dengan `password_hash()` (bcrypt/argon sesuai PHP).
- Sesi memakai cookie `HttpOnly`, `SameSite=Lax`; setiap request POST wajib CSRF token.
- Semua query memakai prepared statement.
- Foto analisis disimpan **di luar `public/`** (`storage/private/uploads/analyses/`), hanya bisa diakses pemiliknya melalui `api.php?action=analysis_photo&id=...` setelah login; nama file acak; EXIF hilang karena server melakukan re-encode JPEG.
- Pengguna dapat menghapus analisis (beserta foto & rutinitas terkait), menghapus rutinitas tersimpan, atau menghapus seluruh akun & data dari **Profile**.
- `storage/.htaccess` memblokir akses web langsung bila document root diarahkan ke folder proyek.

---

## 6. Struktur proyek

```
app/
  bootstrap.php            konfigurasi, sesi, helper
  Database.php             skema SQLite + seed 15 produk
  product_data.php         data lengkap 15 produk
  Auth.php                 registrasi/login/profil
  SkinAnalyzer.php         pengukuran foto + skor + insights
  AIService.php            integrasi vision AI opsional
  RecommendationEngine.php product matcher
  RoutineEngine.php        penyusun rutinitas
  CompatibilityEngine.php  aturan kompatibilitas
public/
  index.php                shell aplikasi
  api.php                  REST-like JSON API
  assets/css/styles.css    desain mockup
  assets/js/app.js         SPA (8 tampilan + sheet)
  assets/images/           background SVG, foto model, placeholder scan
  assets/products/         foto resmi 15 produk (lokal)
  assets/fonts/            Cormorant Garamond + DM Sans (lokal)
storage/                   database, upload privat, konfigurasi AI (tidak untuk publik)
start.bat / start.ps1      menjalankan server lokal
```

---

## 7. API ringkas

| Action | Metode | Fungsi |
|--------|--------|--------|
| `session` | GET | sesi, CSRF, user, profil, 15 produk, analisis terakhir, rekomendasi, rutinitas, kompatibilitas |
| `register` / `login` / `logout` | POST | autentikasi |
| `profile_save` | POST | simpan/ubah profil termasuk `language` (`en`/`id`/`es`/`fr`); otomatis menghitung ulang insight, rekomendasi & rutinitas dari analisis terakhir |
| `analyze` | POST | analisis foto + profil → simpan foto, analisis, rekomendasi |
| `recommendations` | GET | rekomendasi analisis terakhir |
| `routine_get` / `routine_save` | GET/POST | ambil / simpan rutinitas |
| `compatibility_check` | POST | periksa 2–3 produk (disimpan ke riwayat) |
| `account_overview` | GET | riwayat analisis & rutinitas |
| `analysis_delete`, `routine_delete`, `account_delete` | POST | hapus data |
| `analysis_photo` | GET | serve foto privat milik user yang login |

---

## 8. Catatan pengujian & batasan

Sudah diuji end-to-end: registrasi, login/logout, unggah foto & validasi, analisis dengan skor bervariasi, rekomendasi terfilter, detail produk, filter, simpan rutinitas, tab Morning/Night, perhitungan ulang setelah ubah profil, kompatibilitas 2 & 3 produk (compatible/caution/not recommended), katalog 15 produk, hapus data, dan alur ke halaman Closing.

Batasan yang perlu diketahui:
- Jenis kulit, sensitivitas, hidrasi, dan sebagian concerns **tidak dapat ditentukan akurat hanya dari foto**; karena itu dikonfirmasi lewat pertanyaan dan digabung dengan metrik visual.
- Engine lokal adalah computer vision statistik, bukan model deep-learning terlatih; akurasinya bergantung pada pencahayaan, posisi wajah, dan kualitas kamera. Untuk analisis visual berbasis model bahasa/vision besar, aktifkan integrasi AI eksternal di bagian 3a.
- Login Google/Apple memerlukan kredensial OAuth masing-masing penyedia; pada build ini tombol tersebut menampilkan penjelasan dan mengarahkan ke login email yang berfungsi. (Apple/Google tidak dipalsukan.)
- Aplikasi ini bersifat edukasi kosmetik dan **bukan alat diagnosis medis**.

---

## 9. Kredit aset

- Foto produk & beberapa foto model: halaman produk resmi Aveeno US (`aveeno.com`), disimpan lokal untuk demo edukasi. Merek Aveeno adalah milik pemiliknya masing-masing.
- Foto model dashboard: foto yang diberikan pengguna untuk hero aplikasi (disimpan lokal sebagai `public/assets/images/hero-model-clean.png`; hanya tepi foto yang dilembutkan agar menyatu dengan latar hero, wajah tidak diubah).
- Foto placeholder wajah scanner: Unsplash (lisensi Unsplash) — `photo-1580489944761-15a19d654956`.
- Ilustrasi latar (silk, oat, jar) dibuat khusus sebagai SVG di proyek ini.
- Font: Cormorant Garamond & DM Sans (SIL Open Font License), di-host lokal.

---

## 10. Deployment ke Vercel

Aplikasi ini **PHP + SQLite**, bukan proyek Node/Next.js, sehingga tidak memerlukan `package.json` atau build step frontend. Agar Vercel menjalankan PHP (bukan mengunduh file `.php`), konfigurasi berikut sudah ditambahkan:

| File | Fungsi |
|------|--------|
| `vercel.json` | Framework `null`, Build Command kosong, Output Directory `public`, dua function PHP (`api/app.php`, `api/api.php`) dengan runtime `vercel-php@0.9.0`, dan rewrite `/`, `/index.php`, `/api.php`. |
| `.vercelignore` | Mengecualikan `public/index.php` dan `public/api.php` dari output statis Vercel supaya file PHP lokal tidak pernah disajikan sebagai download. |
| `api/app.php` | Function Vercel untuk halaman aplikasi (`/` dan `/index.php`). |
| `api/api.php` | Function Vercel untuk seluruh request API (`/api.php?action=...`). |
| `api/php.ini` | Override runtime: `display_errors=Off`, memory 512M, upload 10M, session `/tmp`. |
| `app/render_app.php`, `app/api_controller.php` | Kode bersama yang dipakai front controller lokal (`public/*.php`) dan function Vercel (`api/*.php`). |
| `app/bootstrap.php` | Pada Vercel (`VERCEL=1`) atau storage read-only, database demo + upload privat disalin ke `/tmp/aveeno-storage` agar SQLite, session, dan foto tetap berfungsi selama instance hidup. |

### Setting Vercel yang benar
- **Framework Preset:** Other (biarkan `vercel.json` yang menentukan; jika dashboard memaksa, pilih **Other**)
- **Root Directory:** `.` (root repo)
- **Build Command:** kosong / biarkan default (tidak ada build step)
- **Output Directory:** `public`
- **Install Command:** default / kosong (tidak ada dependency Node)
- **Environment Variables (opsional):** `AVEENO_AI_API_KEY`, `AVEENO_AI_BASE_URL`, `AVEENO_AI_MODEL` untuk model vision eksternal.

### Mengapa sebelumnya file terunduh?
Repo belum memiliki `vercel.json` dan runtime PHP. Vercel memperlakukan repo sebagai situs statis biasa dan menyajikan `public/index.php` sebagai file mentah, sehingga browser mengunduhnya. Sekarang `/` di-rewrite ke function `api/app.php` yang dieksekusi runtime PHP dan mengembalikan `text/html`; aset `/assets/*` tetap disajikan statis dari folder `public`.

### Catatan penting penyimpanan serverless
Di Vercel, filesystem function **read-only kecuali `/tmp`** dan `/tmp` bersifat **sementara** (reset saat instance dingin/baru). Database SQLite, akun yang baru dibuat, foto analisis, dan rutinitas tersimpan akan kembali ke data demo awal saat cold start. Untuk demo/portofolio alur ini sudah berfungsi; untuk produksi dengan data permanen, pindahkan SQLite ke database eksternal (mis. Turso/libSQL) dan foto ke object storage (mis. Vercel Blob/S3). Skema database lokal tidak diubah.

### Langkah push & redeploy
1. Commit dan push perubahan (`vercel.json`, `.vercelignore`, `api/`, `app/`, pembaruan `public/index.php` & `public/api.php`, `.gitignore`).
2. Buka dashboard Vercel → project → **Settings → Build & Development Settings** → pastikan **Build Command** dikosongkan, **Output Directory** = `public`, **Framework Preset** = Other.
3. Buka tab **Deployments** → deployment terbaru → **Redeploy** (atau push ke `main` akan otomatis memicu deployment baru).
4. Buka URL Vercel; halaman login aplikasi harus tampil sebagai HTML, bukan file yang terunduh.

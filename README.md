# HustleOS Space — Personal Life & Hustle Dashboard (PWA)

**HustleOS Space** adalah dashboard produktivitas pribadi berbasis web & **Progressive Web App (PWA)** berdesain **Dark Tactile 3D Claymorphism** untuk membantu menjaga disiplin harian dalam satu tempat: menahan belanja impulsif, menjaga rutinitas dasar tanpa kebablasan main game, mencegah lupa membalas chat penting, dan memantau peluang proyek freelance web/backend secara otomatis.

---

## Fitur Utama

### 1. Boot Preloader & Keamanan PIN Single-User (`/lock`)
- **Preloader 4-Tahap:** Animasi logo monogram **H** dan tipografi **HustleOS** saat aplikasi pertama kali dibuka, lalu langsung diarahkan ke layar kunci.
- **Kunci PIN 4–6 Digit:** Melindungi data keuangan, WhatsApp, dan freelance dengan pembatasan percobaan (*rate limit* 10 percobaan per menit), tombol **Kunci** cepat di header, serta pengaturan ubah/nonaktifkan PIN langsung dari workspace.
- **Siap Reverse Proxy / Tunnel HTTPS:** Konfigurasi `trustProxies` siap diakses lewat domain HTTPS (seperti Cloudflare Tunnel) maupun lokal.

### 2. Portal Ekosistem & Command Hub (`/`)
- **Beranda Portal:** Ringkasan dan akses cepat ke tiga modul inti (**Dashboard Keuangan**, **Dashboard WhatsApp**, dan **Dashboard Freelance**) dengan animasi transisi & *skeleton loading*.
- **Aksi Cepat (`Ctrl + K`):** *Command palette* untuk berpindah modul, memicu putaran gabut, atau mencari aksi dalam sekali tekan.
- **Installable PWA:** Dilengkapi `manifest.json` dan Service Worker (`sw.js`) agar bisa dipasang sebagai aplikasi *standalone* di desktop Windows maupun layar utama HP Android/iOS.

### 3. Safe-to-Spend & Intelijen Keuangan (`/keuangan`)
- **Jatah Harian Dinamis (`Safe-to-Spend`):** Menghitung batas aman pengeluaran per hari secara real-time berdasarkan sisa saldo bersih dibagi sisa hari pada siklus budget aktif, disertai indikator **Safe Mode** vs **Mode Rem** bila pengeluaran hari ini melampaui jatah.
- **Tagihan Terkunci (*Locked Bills*):** Memisahkan alokasi tagihan wajib (kos, internet, listrik, dll.) supaya tidak ikut terhitung ke uang bebas harian.
- **Wishlist Cooldown 48 Jam:** Menahan pembelian impulsif dengan *countdown* 48 jam sebelum tombol **Beli Sekarang** diaktifkan.
- **Intelijen Keuangan:** Grafik tren pengeluaran 7 hari vs jatah aman, **Simulator Anti-Boros** (*"Kalau Beli Ini, Jatah Besok Jadi Berapa?"*), kalkulator daya tahan saldo **m-Banking**, serta timeline siklus & arus kas.

### 4. Anchor Rutinitas & Activity Gabut *(Tersedia di Semua Dashboard)*
- **Anchor Rutinitas:** 3 checklist harian cepat (*Mandi*, *Makan Siang*, *Makan Malam*) lengkap dengan progress bar harian di Hero Banner dan Sidebar.
- **Activity Gabut Roulette + Barter Waktu Game:** Memilih misi fokus 15–25 menit secara acak beserta timer (*Mulai / Jeda / Reset*) dan bonus reward waktu main game. Memiliki aturan pintar yang memprioritaskan saran *apply* saat masih ada lowongan proyek baru.

### 5. Dashboard WhatsApp — Reply Queue & Bot 2-Arah (`/whatsapp`)
- **Anti-Lupa Chat (`Reply Queue`):** Input cepat nama kontak/grup & nomor WA dengan prioritas **Klien** (selalu tampil paling atas) vs **Normal**, filter antrean (*Semua*, *Klien*, *Bisa Balas Langsung*), sinkronisasi live, serta tombol buka langsung ke **WA Web**.
- **Webhook MacroDroid:** Endpoint `/api/whatsapp/webhook` untuk meneruskan notifikasi pesan masuk dari HP langsung ke daftar antrean.
- **Integrasi WAHA (Docker Opsional):** Koneksi WhatsApp via Scan QR / Pairing Code, balas chat langsung dari web, serta pengaturan **Chatbot Rules & AFK Mode** (*auto-reply* berbasis kata kunci & cooldown).

### 6. Multi-Source Freelance Radar & Pitch Studio (`/freelance`)
- **Auto-Fetch & Monitor Web Real-Time:** Mengambil lowongan web, Laravel, PHP, API, backend, frontend, dan fullstack secara paralel dari **7 sumber publik**: `Reddit r/forhire`, `RemoteOK`, `Remotive`, `Jobicy`, `Himalayas`, `We Work Remotely`, dan `Freelancer.com` (`php artisan jobs:fetch` dijadwalkan setiap 5 menit via Laravel Scheduler + tombol **Scan Web Live**).
- **4 Kartu KPI & Funnel 3D:** Ringkasan jumlah *Total Radar*, *Match Skill*, *Sudah Apply*, dan *Interview* lengkap dengan visualisasi *Funnel Proyek* dan *Donut Chart* 3D.
- **Pitch Studio & Follow-Up Reminder:** *One-click* salin template pitch (*Direct*, *Laravel*, *Singkat*) yang otomatis membuka link lowongan dan mengubah status menjadi `applied`, pengingat *follow-up* untuk lamaran yang belum dibalas, serta dukungan alert WhatsApp otomatis untuk lowongan yang cocok.

---

## Tech Stack

- **Laravel 13** (PHP 8.3)
- **MySQL**
- **Blade Templates**
- **Tailwind CSS v4** (Vite)
- **Alpine.js**
- **PWA** (`manifest.json` & Service Worker)
- **WAHA Docker** *(opsional untuk fitur QR & bot WhatsApp 2-arah)*

---

## Menjalankan Secara Lokal (Ringkas)

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
# Sesuaikan konfigurasi database MySQL (DB_*) di .env
php artisan migrate --seed
npm run build
php artisan serve --host=0.0.0.0 --port=8000
```

Opsional:
- Jalankan `php artisan schedule:work` untuk penjadwalan otomatis `jobs:fetch` setiap 5 menit.
- Jalankan `docker compose up -d` jika ingin mengaktifkan container WAHA (`WAHA_BASE_URL`, `WAHA_API_KEY`, dan `WHATSAPP_WEBHOOK_TOKEN` di `.env`).

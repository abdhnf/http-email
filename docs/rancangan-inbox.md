# Rancangan: Inbox (terima, baca, balas)

Status: **fase 1–4 selesai di branch `feat/inbox`**, fase 5 kurang impor D1, fase 6 belum (26 Des 2026). Perbedaan dengan rancangan: bagian 12
Target: mailroute (Laravel 13, Livewire 4, PostgreSQL, Tailwind 4) + satu Cloudflare Worker kecil
Branch: `feat/inbox`

## 1. Ringkasan

mailroute sudah bisa mengirim. Rancangan ini menambahkan sisi menerima, sehingga satu aplikasi dan satu
login di `send.srvx.my.id` mengelola email masuk dan keluar. Fungsi terima yang sekarang ada di repo
`cloud-mail-flare` (`cfmail.uns.web.id`) dipindahkan ke sini, lalu repo itu diarsipkan.

```mermaid
flowchart LR
    S[Pengirim] --> CF[Cloudflare Email Routing]
    CF --> W[Worker mailroute-inbound]
    W -- 1. simpan .eml utuh --> R2[(R2: pending/)]
    W -- 2. POST bertanda tangan --> E[mailroute /inbound/email]
    E --> P[ParseInboundEmailJob]
    P --> DB[(PostgreSQL)]
    DB --> UI[Dashboard: Inbox]
    UI -- Balas --> I[EmailIntake + SendEmailJob]
    I --> PR[Provider: Brevo, SMTP, ...]
    CR[Cron 5 menit] -. kirim ulang .-> E
    R2 -.-> CR
```

Prinsip utama:

1. **Email tidak boleh hilang.** Worker menyimpan email ke R2 sebelum menerimanya. Kalau srv-prod mati, email
   menunggu di R2 dan dikirim ulang.
2. **Balasan tidak membuat jalur kirim baru.** Balasan adalah baris `emails` biasa lewat `EmailIntake`, jadi
   routing, kuota, failover, dan retry tetap berlaku.
3. **Worker sebodoh mungkin.** Tidak mem-parse MIME dan tidak punya database. Semua logika ada di Laravel.

### Masuk versi pertama

Terima, baca, cari sederhana, tandai baca/bintang/arsip/hapus, unduh lampiran, balas, balas semua,
teruskan, akses per mailbox, banyak domain (3.4), notifikasi Telegram sederhana.

### Tidak masuk versi pertama

IMAP/POP3, label dan filter otomatis, tanda tangan email, balasan otomatis, draf, perintah bot Telegram
(buat user, reset password, dan sejenisnya di Mail Flare), API publik untuk inbox.

## 2. Kondisi sekarang

### 2.1 Yang dipakai ulang dari repo ini

| Bagian | Lokasi | Pemakaian |
| --- | --- | --- |
| Validasi dan antrean kirim | `app/Services/EmailIntake.php` | `normalize()` + `create()` untuk balasan |
| Job kirim | `app/Jobs/SendEmailJob.php` | Tidak diubah |
| Alamat | `app/Support/Address.php` | `emailOnly()`, `displayName()`, `domainOf()` |
| Izin | `app/Auth/Permission.php` | Tambah grup `Inbox` |
| Tampilan isi email | `resources/views/components/email-body.blade.php` | iframe sandbox; perlu tambahan CSP (6.3) |
| Unduh lampiran | `EmailDownloadController::attachment()` | Tiru polanya: selalu download, `nosniff` |
| Pembersihan | `emails:prune` di `routes/console.php` | Harus diubah (4.5) |
| Navigasi | `$sections` di `resources/views/layouts/app.blade.php` | Tambah bagian Inbox |
| Halaman awal per role | `/dashboard/start` di `routes/web.php` | Tambah `view_inbox` => `inbox` |

### 2.2 Kondisi Cloudflare `uns.web.id`

| Hal | Kondisi | Akibat |
| --- | --- | --- |
| Email Routing | Aktif, MX sudah Cloudflare | Tidak perlu mengubah MX |
| Catch-all | Mengarah ke Worker `mailflare-web` | Dipindah paling akhir (bagian 8) |
| `admin@`, `staff@`, `user@` | Aturan khusus, diteruskan ke Gmail | Tidak masuk inbox kecuali aturannya diubah |
| DKIM Brevo | Record sudah ada | Provider Brevo kandidat utama untuk balasan |
| DMARC | `p=none` | Balasan tidak ditolak, tapi keselarasan DKIM tetap perlu dites |

### 2.3 Kondisi srv-prod

- PHP 8.3: `post_max_size` 110M, `memory_limit` 128M. nginx situs: `client_max_body_size 50m`.
  Cukup untuk email 25 MiB, tidak perlu mengubah konfigurasi.
- Ekstensi `mailparse` **tidak ada**, jadi pakai parser PHP murni (5.3).
- Antrean dijalankan `mailroute-worker@1` dan `@2` dengan queue `emails,default`.

### 2.4 Masalah Mail Flare yang tidak boleh terulang

| Masalah | Akibat | Di rancangan ini |
| --- | --- | --- |
| Email mentah dipotong di 250.000 karakter | Lampiran rusak | `.eml` disimpan utuh |
| `Message-ID` dari pengirim dipakai sebagai primary key dengan `ON CONFLICT DO UPDATE` | Email dengan Message-ID sama **menimpa** email lama. Email ke dua user hanya muncul di salah satunya | Kunci adalah UUID buatan Worker. Message-ID hanya data biasa |
| Tidak ada penyimpanan sementara | Email hilang kalau penyimpanan gagal | R2 + kirim ulang |
| Penerima dicocokkan dari bagian sebelum `@` dan header `To` | Email bisa masuk ke orang yang salah, terutama kalau domainnya lebih dari satu | Hanya memakai penerima envelope, dan alamat lengkap harus sama persis |
| User baru selalu memakai satu domain (`MAILFLARE_USER_DOMAIN`) | Domain lain tidak didukung | Mailbox menyimpan alamat lengkap (3.4) |

## 3. Worker `workers/inbound/`

```
workers/inbound/
├── src/index.ts            # email(), scheduled()
├── test/index.test.ts
├── wrangler.toml.example   # wrangler.toml masuk .gitignore
├── package.json
└── README.md
```

| Binding / variabel | Jenis | Isi |
| --- | --- | --- |
| `INBOUND` | R2 bucket | `mailroute-inbound` |
| `MAILROUTE_URL` | var | `https://send.srvx.my.id` |
| `INBOUND_SECRET` | secret | Kunci HMAC, sama dengan `MAILROUTE_INBOUND_SECRET` di Laravel |
| Cron | trigger | `*/5 * * * *` |

Tidak ada route HTTP publik (`workers_dev = false`).

### 3.1 `email(message, env, ctx)`

1. Normalkan penerima envelope (`message.to`): huruf kecil, buang `+tag`.
2. Cek apakah mailbox ada (3.3). Kalau pasti tidak ada: `message.setReject('Unknown recipient')`.
3. Buat `delivery_id` (UUID) dan simpan ke R2 dengan key `pending/<waktu ISO>-<delivery_id>.eml`. Alirkan
   `message.raw` lewat `FixedLengthStream(message.rawSize)`, dan simpan envelope di `customMetadata`.
4. Kalau penyimpanan R2 gagal, **biarkan exception terlempar**. Cloudflare lalu membalas SMTP 4xx sementara,
   sehingga server pengirim boleh mencoba lagi. Jangan `setReject`, karena itu penolakan permanen.
5. `ctx.waitUntil(deliver(key))`: coba kirim langsung ke mailroute.

Email tidak ditampung di memori dan tidak di-hash di Worker, supaya hemat CPU di paket gratis. Checksum memakai
MD5 yang dihitung R2 sendiri. MD5 cukup di sini karena hanya mendeteksi data rusak; keasliannya dijaga HMAC
dan TLS.

### 3.2 `scheduled()`: kirim ulang

1. Perbarui daftar mailbox (3.3).
2. `list({ prefix: 'pending/' })`, lewati objek yang berumur kurang dari 2 menit (mungkin sedang dikirim langsung).
3. Proses paling banyak 15 objek: 10 tertua dan 5 terbaru, supaya beberapa email bermasalah tidak
   menghalangi yang lain.
4. Kalau mailroute tidak bisa dihubungi (timeout, 502–504, 52x), hentikan putaran ini.

| Balasan mailroute | Tindakan Worker |
| --- | --- |
| 200 / 202 | Hapus objek dari R2 |
| 404 mailbox tidak ada, 413, 422 | Pindahkan ke `failed/`, tulis log error |
| 401 | Tetap di `pending/`, tulis log error (secret atau jam salah) |
| 429, 5xx, timeout | Tetap di `pending/`, coba lagi pada putaran berikutnya |
| Sudah lebih dari 7 hari di `pending/` | Pindahkan ke `failed/` |

Beri `failed/` lifecycle rule R2 30 hari. **Jangan** memasang lifecycle rule di `pending/`.

### 3.3 Daftar mailbox

Worker perlu tahu alamat yang sah supaya email salah alamat ditolak saat SMTP dan pengirim diberi tahu.

- Cron mengambil `GET /inbound/mailboxes` (bertanda tangan) dan menyimpannya di R2 `config/mailboxes.json`.
- Saat email masuk: kalau alamat ada di daftar, langsung terima.
- Kalau tidak ada, tanya mailroute secara langsung dengan timeout 5 detik. Mailbox yang baru dibuat jadi langsung
  bisa menerima email.
- Kalau mailroute tidak menjawab, **terima dan simpan**. Jangan menolak kalau belum pasti.

### 3.4 Banyak domain

Satu Worker dan satu mailroute melayani semua domain. Tidak ada domain yang ditulis di kode atau di konfigurasi
Worker; sumber kebenarannya hanya `mailboxes.address`.

Aturan pencocokan:

- Alamat lengkap harus sama persis setelah dinormalkan (huruf kecil, tanpa `+tag`). `info@uns.web.id` dan
  `info@abdhnf.my.id` adalah dua mailbox yang berbeda.
- **Jangan** mencocokkan bagian sebelum `@` saja, dan jangan memakai domain default sebagai cadangan.
- Penerima diambil dari envelope (`message.to`), bukan header `To`.
- Normalisasi di Worker dan Laravel harus sama. Pakai daftar contoh yang sama untuk tes keduanya.

Menambah domain baru:

| # | Langkah | Di mana |
| --- | --- | --- |
| 1 | Pastikan domain ada di **akun Cloudflare yang sama** dengan Worker | Cloudflare |
| 2 | Periksa MX. Kalau sudah dipakai layanan email lain, berhenti dulu: Email Routing akan menggantikannya | DNS |
| 3 | Buat mailbox-nya, supaya email pertama tidak ditolak | Dashboard mailroute |
| 4 | Aktifkan Email Routing, arahkan alamat atau catch-all ke `mailroute-inbound` | Cloudflare |
| 5 | Verifikasi domain di provider pengirim (SPF/DKIM) | Provider dan DNS |
| 6 | Tambahkan routing rule untuk domain pengirim itu (6.4) | Dashboard mailroute |
| 7 | Tes terima dan balas | - |

Tanpa langkah 5 dan 6, domain itu bisa menerima, tapi balasannya berisiko ditolak atau masuk spam. Untuk domain seperti
itu, matikan `can_reply` sampai siap.

Di dashboard: form mailbox meminta alamat lengkap, dan daftar mailbox dikelompokkan per domain memakai
`Address::domainOf()`. Tabel `domains` tersendiri belum diperlukan.

## 4. Database

Semua tabel lewat migration baru. Migration lama tidak diubah.

### 4.1 `mailboxes`

| Kolom | Tipe | Catatan |
| --- | --- | --- |
| `id` | bigint | |
| `address` | string, unik | Alamat lengkap dengan domain, selalu huruf kecil, tanpa `+tag` |
| `display_name` | string, null | Nama pengirim saat membalas |
| `is_active` | boolean | Nonaktif = email ditolak, isi lama tetap ada |
| `telegram_chat_id` | string, null | Tujuan notifikasi |
| `telegram_topic_id` | bigint, null | Topik di grup itu; kosong = General |
| `telegram_content` | boolean, default true | Isi email ikut di notifikasi |
| timestamps | | |

### 4.2 `mailbox_user`

`mailbox_id`, `user_id`, `can_reply` (boolean, default true). Unik pada `(mailbox_id, user_id)`, cascade saat dihapus.

### 4.3 `mail_threads`

`id`, `mailbox_id`, `subject`, `last_message_at`. Index `(mailbox_id, last_message_at)`.

### 4.4 `inbound_emails`

| Kolom | Tipe | Catatan |
| --- | --- | --- |
| `id` | uuid, primary | = `delivery_id` dari Worker, sekaligus kunci anti-duplikat |
| `mailbox_id` | FK | `restrictOnDelete`, supaya email tidak ikut terhapus diam-diam |
| `thread_id` | FK, null | Diisi setelah parse |
| `envelope_from`, `envelope_to` | string | Dari SMTP |
| `message_id` | string(998), null, index biasa | **Bukan unik**: nilainya dikendalikan pengirim |
| `in_reply_to` | string, null | |
| `references` | jsonb, null | |
| `from_email`, `from_name` | string, null | Dari header, bisa dipalsukan |
| `to`, `cc`, `reply_to` | jsonb, null | |
| `subject` | text, null | |
| `text`, `html` | text, null | |
| `snippet` | string(255), null | |
| `auth_results` | text, null | Header `Authentication-Results`, kalau ada |
| `raw_path`, `raw_size` | string, bigint | `inbound/2026/12/<id>.eml` di disk `local` |
| `status` | string(12) | `received` / `parsed` / `failed` |
| `parse_error` | text, null | |
| `is_read`, `is_starred` | boolean | Berlaku bersama untuk semua anggota mailbox |
| `archived_at`, `trashed_at` | timestamp, null | |
| `received_at` | timestamp | Dari Worker |
| timestamps | | |

Index: `(mailbox_id, trashed_at, archived_at, received_at)`, `(thread_id, received_at)`, `message_id`.

`inbound_attachments`: `inbound_email_id`, `filename`, `content_type`, `content_id`, `path`, `size`.

PostgreSQL menolak byte NUL di kolom teks. Buang `\0` dan ubah ke UTF-8 yang valid sebelum menyimpan.

### 4.5 Perubahan pada tabel `emails`

Tambah `mailbox_id`, `thread_id`, dan `sent_by_user_id` (semua nullable, `nullOnDelete`). Diisi hanya untuk balasan
dan kiriman dari Inbox. Tiga tempat **wajib** ikut diubah:

1. **`emails:prune`** menghapus email keluar setelah `retention_days` (default 30). Tanpa pengecualian, balasan
   akan hilang dari percakapan. Lewati baris dengan `mailbox_id` terisi.
2. **API publik** (`EmailController`): API key full access bisa melihat dan mengubah semua baris `emails`.
   Tambahkan `whereNull('mailbox_id')` pada `index`, pencarian cursor, dan pencarian per id.
3. **Send log dan `.eml`**: pemegang `view_email_content` bisa membaca semua isi email. Untuk baris dengan `mailbox_id`,
   isi dan lampirannya hanya boleh dibuka oleh anggota mailbox. Berlaku juga untuk *duplicate* di `Compose`.
   Sejak 2 Januari 2027 barisnya sendiri juga hanya tampil untuk anggota (`Email::visibleTo()`), termasuk di pencarian, hitungan,
   dan ekspor CSV, karena subjek dan penerimanya sama rahasianya.

## 5. Laravel: menerima

```
app/Inbound/SignatureVerifier.php
app/Inbound/MimeParser.php
app/Inbound/ThreadResolver.php
app/Http/Controllers/InboundController.php
app/Http/Middleware/VerifyInboundSignature.php
app/Jobs/ParseInboundEmailJob.php
app/Jobs/NotifyInboundTelegramJob.php
```

### 5.1 Tanda tangan

```
X-Mailroute-Timestamp: 1798264800
X-Mailroute-Envelope:  base64url(JSON)
X-Mailroute-Signature: hex(HMAC-SHA256(secret, METHOD + "\n" + PATH + "\n" + timestamp + "\n" + envelope))
```

```json
{"delivery_id":"uuid","from":"a@contoh.id","to":"info@uns.web.id","size":18234,"md5":"hex","received_at":"ISO 8601"}
```

- Bandingkan dengan `hash_equals()`. Tolak kalau selisih waktu lebih dari 5 menit. Pengiriman ulang membuat tanda
  tangan baru.
- Untuk `GET /inbound/mailboxes`, envelope adalah string kosong.
- Kalau `MAILROUTE_INBOUND_SECRET` kosong, endpoint membalas 503. Jangan pernah menganggap kosong sebagai lolos.
- Dukung `MAILROUTE_INBOUND_SECRET_PREVIOUS` supaya secret bisa diganti tanpa memutus email.

### 5.2 `POST /inbound/email`

Isi request adalah `.eml` mentah dengan `Content-Type: message/rfc822`. Daftarkan di `routes/api.php`, **di luar** grup
`$routes` (supaya tidak punya versi `/v1` dan tidak memakai API key). Grup itu tidak memakai CSRF.
`ApiError::isApiRequest()` tidak mencakup `inbound/*`, jadi kembalikan JSON secara eksplisit.

1. Middleware memeriksa tanda tangan **sebelum** isi dibaca.
2. Kalau `delivery_id` sudah ada, balas 200 tanpa melakukan apa-apa.
3. Cari mailbox aktif dari `to`. Kalau tidak ada, balas 404.
4. Tulis isi ke berkas sementara secara streaming (`$request->getContent(true)`), sambil menghitung ukuran dan MD5.
   Kalau tidak cocok, balas 500 supaya dikirim ulang. Batas ukuran 26 MiB, selebihnya 413.
5. Pindahkan ke `raw_path`, simpan baris `received`, dispatch `ParseInboundEmailJob` dengan `afterCommit()`.
   Dua request bersamaan: tangkap `UniqueConstraintViolationException` dan balas 200.
6. Balas 202.

`delivery_id` harus divalidasi sebagai UUID karena dipakai untuk membentuk path berkas.

### 5.3 Parse

```bash
composer require zbateson/mail-mime-parser:^4.0
```

Paket ini PHP murni dan mendukung PHP 8.1+ (terbaru 4.0.9, 9 Nov 2026).

- Job masuk queue `default`, sehingga email keluar tetap didahulukan. `tries = 3`.
- Kalau parse gagal, status menjadi `failed` tapi email tetap tampil di Inbox dengan tombol unduh `.eml`.
- Job harus aman diulang: hapus lampiran lama milik email itu sebelum menulis ulang.
- Nama berkas lampiran dari pengirim hanya disimpan di database. Path di disk memakai nomor urut:
  `inbound-attachments/<id>/<n>.bin`.
- Tes dengan email 25 MB pada `memory_limit` 128M. Batasi jumlah part MIME (misalnya 200).

### 5.4 Percakapan

Cari dari `In-Reply-To` lalu `References`, **hanya di mailbox yang sama**:

1. Cocok dengan `inbound_emails.message_id`: pakai thread itu.
2. Cocok dengan `emails.provider_message_id` (abaikan `<` dan `>`): pakai thread itu.
3. Tidak ada: buat thread baru.

Sebagian provider mengembalikan ID internal, bukan Message-ID asli, jadi langkah 2 tidak selalu cocok. Itu tidak masalah:
balasan kita membawa `References` berisi Message-ID email awal, sehingga balasan berikutnya biasanya cocok di
langkah 1. Jangan mengelompokkan berdasarkan subjek.

## 6. Laravel: membaca dan membalas

### 6.1 Izin

| Permission | Untuk |
| --- | --- |
| `view_inbox` | Membuka menu Inbox, terbatas pada mailbox yang diikuti |
| `manage_mailboxes` | Membuat mailbox dan mengatur anggotanya |

Akses ke isi email = `view_inbox` **dan** terdaftar di `mailbox_user`. Karena `Gate::before` meloloskan Owner untuk semua
permission, keanggotaan harus dicek terpisah lewat satu scope, `Mailbox::accessibleBy($user)`. Semua query Inbox,
unduhan, dan aksi wajib melewati scope itu.

Owner tidak otomatis bisa membaca semua inbox. Ia bisa menambahkan dirinya sebagai anggota, dan itu terlihat di daftar
anggota (lihat keputusan 1 di bagian 10). Sejak 2 Januari 2027 anggota lama juga diberi tahu di Inbox siapa yang ditambahkan
dan oleh siapa, dan orang yang dikeluarkan ikut diberi tahu (`MemberNotice`). Hal yang sama berlaku kalau notifikasi Telegram mailbox dialihkan ke chat lain
atau isi emailnya dinyalakan. Pemberitahuannya tetap ada sampai ditutup.

### 6.2 Halaman

| Route | Komponen | Isi |
| --- | --- | --- |
| `/dashboard/inbox` | `Livewire\Inbox\Index` | Pilihan mailbox, tab Masuk/Bintang/Arsip/Sampah, cari, jumlah belum dibaca |
| `/dashboard/inbox/{thread}` | `Livewire\Inbox\Show` | Percakapan masuk dan keluar, lampiran, balas |
| `/dashboard/mailboxes` | `Livewire\Mailboxes` | Kelola mailbox dan anggota |
| `/dashboard/inbox/{email}/eml` dan `/attachments/{id}` | `InboundDownloadController` | Unduhan |

Pakai komponen `x-ui.*` yang ada dan ikuti gaya halaman Emails. Perbarui daftar dengan `wire:poll.30s.visible`.

### 6.3 Menampilkan email dari luar

Email masuk adalah konten tidak tepercaya, berbeda dari email keluar yang ditulis sendiri.

- Tetap di iframe `sandbox` **tanpa** `allow-scripts` dan `allow-same-origin`.
- Sisipkan CSP di awal `srcdoc`: `default-src 'none'; style-src 'unsafe-inline'; img-src data:`. Gambar luar
  jadi terblokir, sehingga pelacak tidak tahu kapan email dibuka. Tombol **Tampilkan gambar** menambahkan `https:`.
- Tambahkan sebagai prop baru di `email-body.blade.php`, supaya tampilan email keluar tidak berubah.
- Gambar `cid:` diganti menjadi `data:` hanya untuk PNG, JPEG, GIF, dan WebP. Jangan SVG.
- Tampilkan alamat pengirim lengkap di samping nama. Kalau `auth_results` menunjukkan DMARC gagal, beri peringatan.

### 6.4 Balas dan teruskan

`App\Inbound\ReplyComposer` membuat payload, lalu memanggil `EmailIntake::normalize()` dan `create()`:

| Field | Nilai |
| --- | --- |
| `from` | `display_name <address>` mailbox, **ditentukan server**, bukan dari input browser |
| `reply_to` | Alamat mailbox |
| `to` | `Reply-To` email masuk, kalau kosong `From` |
| `cc` | Hanya untuk balas semua, tanpa alamat mailbox sendiri |
| `headers` | `In-Reply-To`, dan `References` lama + Message-ID email itu |
| `tags` | `source:inbox` |
| `html` | Isi dari editor Tiptap, dibersihkan `App\Inbound\MessageHtml` (hanya format yang dikenal) |
| `text` | Diturunkan dari `html` |

- Buang CR/LF dari nilai header yang berasal dari email masuk.
- `EmailIntake::create()` langsung men-dispatch job. Tambahkan parameter opsional untuk `mailbox_id`, `thread_id`, dan
  `sent_by_user_id`, supaya tersimpan dalam transaksi yang sama.
- Cek `can_reply` di server.
- Kutipan email asli di balasan selalu berupa teks, juga di bagian HTML, supaya markup pengirim tidak ikut masuk.
- Meneruskan menyertakan lampiran asli, dengan batas 40 MB yang sudah ada.

**Perhatian pada provider:** email dari Inbox berangkat dengan alamat mailbox. *Default sender* di domain yang sama tidak
menggantinya, dan provider yang *Default sender*-nya di domain lain dilewati, juga sebagai cadangan terakhir. Provider
tanpa *Default sender* tetap dicoba, jadi pastikan domain mailbox (misalnya `uns.web.id`) sudah terverifikasi di sana.
Kalau tidak ada provider aktif yang cocok, email langsung `failed` dengan penjelasannya.

Pengecualian: provider yang dipilih sendiri lewat **Send via**. Kalau *Default sender*-nya di domain lain, email berangkat dengan
alamat itu dan mailbox menjadi Reply-To, sama seperti halaman Send. Provider seperti Brevo menerima pengirim yang tidak terdaftar
lewat SMTP lalu membuangnya, jadi mailroute tidak akan tahu kalau alamat mailbox dipertahankan.

### 6.5 Telegram

Setelah parse, kalau `telegram_chat_id` terisi, dispatch `NotifyInboundTelegramJob`. Kirim pengirim, subjek, nama lampiran, isi
email, dan tautan ke dashboard. Isi bisa dimatikan per mailbox (`telegram_content`). `TelegramContent` mengubah HTML email menjadi
format yang dikenal Telegram dan mengirimnya dengan `sendRichMessage`; kalau ditolak, dipakai `sendMessage` yang lebih sederhana,
lalu pemberitahuan tanpa isi. Gambar tidak ikut, karena Telegram akan mengambilnya dari server pengirim. Pakai `parse_mode` HTML dengan `e()`; MarkdownV2 mudah salah escape. Token bot disimpan
terenkripsi di `settings`, seperti `captcha_secret`. Kegagalan Telegram tidak boleh menggagalkan email.

Satu grup bisa punya satu topik per mailbox (`telegram_topic_id`, dikirim sebagai `message_thread_id`). Kalau topiknya sudah
dihapus, notifikasi dikirim sekali ke General dan dicatat di log; ID-nya tidak dihapus. ID topik hanya berlaku di grup asalnya,
jadi mengganti chat ID mengosongkannya. Topik 1 (General) ditolak Telegram sebagai tujuan, jadi form memintanya dikosongkan.

### 6.6 Retensi

Setting baru `inbound_retention_days`, default `null` (simpan selamanya). Email di Sampah dihapus setelah 30 hari beserta
`.eml` dan lampirannya. Tambahkan ke jadwal pembersihan yang ada.

## 7. Pengujian

Ikuti pola repo: skema `testing` dan `FakeDriverFactory`.

| Tes | Yang dibuktikan |
| --- | --- |
| `InboundSignatureTest` | Salah, kedaluwarsa, secret kosong, dan secret lama saat rotasi |
| `InboundEmailTest` | Tersimpan utuh, kiriman ganda aman, mailbox tidak ada = 404, MD5 salah = 500 |
| `InboundMessageIdTest` | Dua email dengan Message-ID sama tidak saling menimpa; satu email ke dua mailbox masuk ke keduanya |
| `InboundMultiDomainTest` | `info@` di dua domain masuk ke mailbox masing-masing; `budi@domain-b` ditolak walau `budi@domain-a` ada; `+tag` dan huruf besar cocok; balasan memakai domain mailbox-nya |
| `MimeParserTest` | Multipart, charset non-UTF-8, subjek ter-encode, `cid:`, byte NUL, email rusak |
| `InboxAccessTest` | Bukan anggota = 404 di semua halaman dan unduhan, termasuk untuk Owner |
| `InboxReplyTest` | `from` tidak bisa dipalsukan, header percakapan benar, `can_reply` dihormati |
| `EmailIsolationTest` | Balasan tidak muncul di API publik dan tidak terhapus `emails:prune` |
| Tes Worker | R2 gagal = exception, mailroute mati = tetap `pending/`, 202 = dihapus |

Simpan contoh `.eml` di `tests/Fixtures/inbound/` dengan data karangan, bukan email asli.

**Di srv-dev:** Cloudflare tidak bisa menjangkau `172.30.30.229`, jadi pakai Worker lokal yang meniru email masuk dan R2:

```bash
cd workers/inbound && npx wrangler dev      # MAILROUTE_URL=http://172.30.30.229:8090 di .dev.vars
curl -X POST 'http://localhost:8787/cdn-cgi/handler/email?from=a@contoh.id&to=info@uns.web.id' \
  --data-binary @../../tests/Fixtures/inbound/sederhana.eml
```

## 8. Pindah dari Mail Flare tanpa memutus email

Mail Flare tetap berjalan sampai langkah terakhir.

| # | Langkah | Rollback |
| --- | --- | --- |
| 1 | Backup database mailroute, deploy Laravel, jalankan migration, `queue:restart` | Kembalikan kode; tabel baru tidak mengganggu |
| 2 | Buat bucket R2, deploy Worker `mailroute-inbound` | Hapus Worker |
| 3 | Buat mailbox `tes-inbox@uns.web.id` dan aturan khusus alamat itu ke Worker baru | Hapus aturan |
| 4 | Tes nyata: email biasa, lampiran 20 MB, balas, hentikan sementara akses Worker ke mailroute lalu pulihkan | - |
| 5 | Buat mailbox untuk semua user Mail Flare, impor email lama dari D1 | - |
| 6 | Arahkan catch-all ke `mailroute-inbound` | Arahkan lagi ke `mailflare-web` |
| 7 | Pantau 2 minggu: `pending/` kosong, `failed/` diperiksa | Sama dengan langkah 6 |
| 8 | Hapus Worker `mailflare-web` dan arsipkan repo lama | Deploy ulang dari repo |

Catatan:

- Wrangler belum bisa mengarahkan **catch-all** ke Worker. Gunakan dashboard atau API
  `PUT /zones/<zone>/email/routing/rules/catch_all`. Aturan per alamat (langkah 3) bisa lewat Wrangler.
- Email lama dari D1 bisa tidak lengkap karena batas 250.000 karakter. Tandai sebagai impor.
- Cloudflare Bot Fight Mode atau aturan WAF di `send.srvx.my.id` dapat memblokir Worker. Kalau langkah 4 mendapat
  403, buat pengecualian untuk `/inbound/*`.

## 9. Tahap pengerjaan

Setiap tahap bisa di-merge sendiri. Menu Inbox belum terlihat sampai role diberi izin.

- [x] **Fase 1: terima.** Migration, model, tanda tangan, endpoint, parser, dan tesnya.
- [x] **Fase 2: Worker.** `workers/inbound/` beserta tes dan README. Coba lewat `wrangler dev`.
- [x] **Fase 3: baca.** Izin, scope akses, halaman Mailboxes (per domain) dan Inbox, unduhan, CSP.
- [x] **Fase 4: balas.** `ReplyComposer`, kolom baru di `emails`, dan **tiga perubahan di 4.5**.
- [x] **Fase 5a: pelengkap.** Telegram dan retensi.
- [ ] **Fase 5b: impor D1.** Butuh skema database Mail Flare.
- [ ] **Fase 6: pindah.** Bagian 8.

Selesai kalau: email 20 MB sampai utuh, email yang masuk saat mailroute mati muncul sendiri setelah hidup, balasan
masuk ke percakapan yang sama di Gmail, dua domain tidak saling tercampur, dan bukan anggota tidak bisa membuka isi mailbox lewat jalur mana pun.

## 10. Yang perlu diputuskan

| # | Pertanyaan | Saran |
| --- | --- | --- |
| 1 | Bolehkah Owner membaca semua inbox? | Tidak otomatis; harus menambahkan diri sebagai anggota |
| 2 | Berapa lama email masuk disimpan? | Selamanya dulu, tinjau setelah ada data ukuran |
| 3 | Domain aplikasi | Tetap `send.srvx.my.id`; `cfmail.uns.web.id` bisa dialihkan ke sana nanti |
| 4 | `admin@`, `staff@`, `user@` | Tetap ke Gmail sampai Inbox stabil |
| 5 | Domain mana saja yang menerima email? | Mulai dari `uns.web.id`; tambah domain lain setelah Inbox stabil |

## 11. Risiko

| Risiko | Penanganan |
| --- | --- |
| R2 perlu diaktifkan di akun Cloudflare | Aktifkan sebelum fase 6. Paket gratisnya 10 GB per bulan, dan `pending/` normalnya hampir kosong |
| Batas CPU Workers paket gratis | Worker hanya mengalirkan data. Tes dengan email 20 MB dan pantau log `EXCEEDED_CPU` |
| srv-prod mati lama | Inbox tidak bisa dibuka, tapi email aman di `pending/` sampai 7 hari, lalu di `failed/` 30 hari |
| Disk penuh | `.eml` dan lampiran tersimpan dua kali. Pantau ukuran `storage/app` |
| Backup | Backup database saja tidak cukup; `inbound/` dan `inbound-attachments/` harus ikut |

## 12. Perbedaan implementasi dengan rancangan

| Bagian | Yang dibuat | Alasan |
| --- | --- | --- |
| 4.5 | `emails.mailbox_id` memakai `restrictOnDelete`, bukan `nullOnDelete` | Kalau menjadi null, balasan lama ikut terbaca di Send log dan API publik |
| 4.5 | `emails:prune` melewati baris dengan `thread_id`, bukan `mailbox_id` | Setelah percakapannya dihapus, balasannya ikut retensi biasa dan tidak tertinggal selamanya |
| 3.2 | 401, 403, 3xx, dan balasan lain yang tidak dikenal tetap di `pending/` | Hanya 404, 413, dan 422 yang berarti emailnya memang ditolak |
| 3.2 | Penanda R2 `config/requeue` mengirim ulang isi `failed/` | Wrangler tidak bisa menyalin envelope di `customMetadata`, jadi pemindahan manual akan merusaknya |
| 5.3 | `inbound:recover` tiap 30 menit | Email yang tersimpan tapi gagal masuk antrean tetap diproses |
| 5.3 | Isi teks dan HTML di database dibatasi 2 MB | Menjaga batas memori; `.eml` tetap utuh |
| 6.4 | `cid:` diberi ID baru saat diteruskan | Symfony Mailer menolak Content-ID tanpa `@` |
| 7 | Alamat percakapan memakai `mail_threads.uuid`; alamat lama bernomor dialihkan setelah cek keanggotaan | Nomor urut memperlihatkan jumlah percakapan |
| 7 | Email baru juga diumumkan lewat Reverb (opsional), satu channel privat per user; `wire:poll.30s` tetap ada | Langsung terlihat, dan penerimaan email tidak bergantung pada Reverb |
| 6.5 | Isi email ikut di notifikasi Telegram, bisa dimatikan per mailbox | Diminta setelah dipakai. Semua orang di grup bisa membacanya, dan salinannya tetap ada di Telegram |
| 7 | Balasan dan terusan bisa membawa lampiran baru, total 25 MB | Batas umum server penerima |
| Baru | Halaman Inbox health dan kartu Receiving di Overview: hanya angka, izin `manage_mailboxes` | Pengelola mailbox belum tentu boleh membaca isinya |
| Baru | Cron Worker melaporkan isi `pending/` dan `failed/` lewat header envelope di `GET /inbound/mailboxes` | Header itu sudah ikut ditandatangani, jadi tidak perlu endpoint baru |
| Baru | `inbound:watch` tiap menit mengirim peringatan ke `alert_telegram_chat_id` | Satu pesan per kejadian dan satu saat pulih; mati kalau server mailroute mati, jadi `/up` tetap perlu dipantau dari luar |
| Baru | `emails.inbox_mode` dan `inbound_emails.is_automated` | Terusan bukan balasan; newsletter dan email otomatis tidak menunggu balasan |
| Baru | "Belum dibalas" dihitung dari pesan tertua sejak balasan terakhir | Pengingat dari pengirim tidak mengulang hitungan 24 jam |
| 3.4 | Beberapa Worker: tabel `inbound_workers`, satu per akun Cloudflare, dengan ID, secret, dan daftar domain sendiri. Worker tanpa ID (memakai `MAILROUTE_INBOUND_SECRET`) tetap melayani semua mailbox | Email Routing hanya menjangkau Worker di akun yang sama dengan domainnya. Membatasi Worker lama saat domainnya didaftarkan ke Worker ber-ID akan menolak email selama masa peralihan |
| 3.4 | `delivery_id` milik Worker lain dijawab 422, dan nama file `.eml` memuat ID Worker | Emailnya disimpan di `failed/`, bukan dihapus sebagai kiriman ulang, dan file Worker lain tidak tertimpa |
| 3.4 | Secret lama yang dipertahankan saat rotasi adalah yang terakhir dipakai Worker | Membuat secret baru dua kali sebelum Worker diperbarui tidak memutus Worker |

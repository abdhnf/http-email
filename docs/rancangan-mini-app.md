# Rancangan Mini App Telegram

Status: keempat fase dibuat 2 Januari 2027: menghubungkan akun, masuk, dan membaca (1); balas, teruskan, lampiran, arsip,
bintang, sampah (2); email baru dan folder Sent (3); anggota mailbox, tautan di notifikasi, dan dua kolom (4).
Fase 1 dan layar tulis email sudah dibuka di Telegram Android. Tautan notifikasi dan fase 4 belum dicoba di sana.
Ditulis 1 Januari 2027 berdasarkan dokumentasi [Telegram Mini Apps](https://core.telegram.org/bots/webapps) pada tanggal itu.

## 1. Ringkasan

Mini App adalah halaman web mailroute yang dibuka di dalam Telegram. Isinya Inbox: membaca, membalas, meneruskan, menulis email
baru, dan merapikan percakapan. Pengelola mailbox juga bisa mengatur anggota.

Tiga keputusan membentuk rancangan ini:

1. **Hak akses tidak dibuat ulang.** Mini App memakai user, role, dan keanggotaan mailbox yang sudah ada. Yang tidak bisa dibuka
   seseorang di dashboard juga tidak bisa dibuka di Telegram, termasuk oleh Owner.
2. **Akun Telegram harus dihubungkan dulu** oleh pemiliknya dari **Your account**. Berada di grup notifikasi tidak memberi akses.
3. **Tidak ada aplikasi kedua.** Halamannya Livewire + Alpine dengan komponen `x-ui.*`, di repo dan server yang sama.

Di luar cakupan: kontak, template, broadcast, provider, routing, API key, user, role, dan Settings. Semuanya tetap di dashboard.

## 2. Siapa bisa apa

Dua syarat selalu dicek bersama: permission dari role, dan keanggotaan di mailbox.

| Layar atau aksi | Permission | Keanggotaan mailbox |
| --- | --- | --- |
| Daftar, cari, baca, unduh lampiran | `view_inbox` | anggota |
| Bintang, arsip, sampah, tandai belum dibaca | `view_inbox` | anggota |
| Balas, balas semua, teruskan | `view_inbox` | anggota dengan *Read and reply* |
| Email baru | `view_inbox` + `send_emails` | anggota dengan *Read and reply*; pengirimnya mailbox itu |
| Atur anggota mailbox | `manage_mailboxes` | tidak perlu, tetapi isi emailnya tetap tertutup |

Contoh hasilnya:

| Orang | Yang terlihat di Mini App |
| --- | --- |
| Anggota `akademik@` dengan *Read only* | Inbox `akademik@`, tanpa tombol Reply dan New email |
| Anggota dua mailbox dengan *Read and reply*, role boleh mengirim | Kedua inbox, pemilih mailbox, Reply, New email |
| Owner yang bukan anggota mailbox mana pun | Mailboxes saja. Inbox kosong dengan penjelasan |
| Pengelola mailbox tanpa `view_inbox` | Mailboxes saja |
| Anggota grup Telegram tanpa akun mailroute | Halaman "This Telegram account is not connected" |

Semua query lewat `Mailbox::accessibleBy($user)` dan `MailThread::accessibleBy($user)`, di setiap permintaan. Mencabut keanggotaan,
role, atau akun langsung berlaku, juga untuk Mini App yang sedang terbuka.

## 3. Membuka Mini App

| Dari | Cara | Catatan |
| --- | --- | --- |
| Profil bot atau chat pribadi dengan bot | Tombol menu, Main Mini App | Diatur sekali di @BotFather |
| Notifikasi di grup atau topik | `https://t.me/<bot>?startapp=t_<uuid percakapan>` | Tombol `web_app` hanya berfungsi di chat pribadi, jadi grup memakai tautan |
| **Your account** di dashboard | `https://t.me/<bot>?startapp=link_<kode>` | Menghubungkan akun, lihat bagian 4 |

Notifikasi mendapat dua tautan: **Open in Telegram** dan **Open in mailroute**. Uuid di tautan bukan rahasia dan tidak memberi akses.
Orang yang tidak berhak mendapat jawaban yang sama untuk percakapan yang ada maupun tidak ada.

Nama bot dibaca dengan `getMe` saat token disimpan, lalu disimpan di Settings.

## 4. Menghubungkan akun

1. User membuka **Your account** (sudah meminta password atau Google lewat `ConfirmedIdentity`) dan menekan **Connect Telegram**.
2. mailroute membuat kode acak 32 byte. Yang disimpan hanya hash-nya, berlaku 10 menit, sekali pakai.
3. Dashboard menampilkan tautan `startapp=link_<kode>` dan QR-nya, supaya bisa dibuka dari HP.
4. Mini App menampilkan kedua akun dan meminta persetujuan, lalu server menyimpan pasangannya.
5. User mendapat email pemberitahuan. Your account menampilkan akun yang terhubung dan tombol **Disconnect**.

Kodenya ikut di `start_param`, yang berada di dalam data bertanda tangan dari Telegram. Karena itu bot tidak perlu menerima pesan,
dan tidak ada webhook baru.

Satu user punya satu akun Telegram, dan sebaliknya. Username tidak pernah dipakai untuk mencocokkan, karena bisa berpindah orang.

## 5. Masuk dan sesi

```
Telegram            Browser di Telegram             mailroute
   |-- initData ---------->|                            |
   |                       |-- buka /miniapp ---------->| cek tanda tangan, umur, sekali pakai
   |                       |                            | cari telegram_user_id, user aktif?
   |                       |                            | SignIn: perlu kode langkah kedua?
   |                       |<-- cookie sesi, tujuan ----|
```

**Pemeriksaan `initData`**
- Tanda tangan Ed25519 di field `signature` diperiksa dengan kunci publik Telegram (`sodium` sudah ada di PHP), bukan HMAC dengan
  token bot. Dengan HMAC, siapa pun yang mengetahui token bot bisa membuat data masuk atas nama user lain, termasuk Owner. Dengan
  Ed25519 data itu tidak bisa dipalsukan. Token yang bocor tetap berbahaya dengan cara lain, lihat bagian 9.
- `auth_date` paling lama 5 menit, dan satu `initData` hanya diterima sekali. Memuat ulang halaman memakai cookie yang sudah ada.
- `initDataUnsafe` hanya untuk tampilan. Data tanpa `signature` ditolak dengan saran memperbarui Telegram.

**Sesi**
- Berakhir lewat `SignIn` dan `DashboardGuard`, seperti cara masuk lain: 12 jam, berhenti saat akun dinonaktifkan atau
  `sign_in_generation` naik.
- Dua akun Telegram di satu HP berbagi cookie, jadi setiap kali dibuka, akun Telegram-nya dicocokkan dengan sesi yang ada.
- Sesi ditandai sebagai milik Mini App. Middleware menolaknya di `/dashboard/*`, jadi sesi dari Telegram tidak bisa membuka
  Settings, Users, atau Your account.
- **Sign out other devices** saja tidak cukup, karena Telegram bisa langsung masuk lagi. Teks di samping tombol itu menunjuk ke
  **Disconnect**.

**Verifikasi dua langkah**
- User yang memakainya memasukkan kode saat pertama kali membuka Mini App di sebuah perangkat.
- Setelah itu perangkat diingat 30 hari dengan token acak di `SecureStorage` Telegram (Bot API 9.0). Di Telegram yang lebih lama,
  kode diminta setiap sesi baru.

## 6. Layar

Teks di layar berbahasa Inggris, sama dengan dashboard. Warna bilah atas pada gambar adalah milik Telegram.

![Inbox, percakapan, dan balasan](rancangan-mini-app/membaca-dan-membalas.png)

| Layar | Isi | Tombol utama Telegram |
| --- | --- | --- |
| Inbox | Pemilih mailbox, cari, folder, daftar percakapan | New email |
| Percakapan | Pesan masuk dan keluar, lampiran, arsip, bintang, belum dibaca, sampah | Reply |
| Balas dan teruskan | To, Cc, Subject, editor Tiptap, lampiran | Send reply |

![Email baru, mailbox, dan menghubungkan akun](rancangan-mini-app/mengirim-mengelola-menghubungkan.png)

| Layar | Isi | Tombol utama Telegram |
| --- | --- | --- |
| Email baru | From berisi mailbox yang boleh dipakai mengirim | Send email |
| Mailboxes | Daftar alamat, lalu anggota per alamat (di gambar digabung) | Save changes |
| Hubungkan akun | Dua akun yang akan dipasangkan | Connect |

Layar lain: kode dua langkah, akun belum terhubung, tidak punya akses, koneksi putus, dan kosong per folder. Masing-masing
menyebutkan penyebab dan langkah berikutnya.

**Kebiasaan Telegram yang diikuti**
- `BackButton` untuk kembali dan `MainButton` untuk satu aksi utama. Tombol utama disembunyikan kalau user tidak berhak.
- `enableClosingConfirmation` dan `disableVerticalSwipes` saat ada tulisan yang belum dikirim.
- Terang atau gelap mengikuti `colorScheme` Telegram. Warna komponen tetap milik mailroute, karena kontrasnya sudah diuji; tema
  buatan user di Telegram tidak menjamin itu.
- Tautan dari isi email dibuka di luar Mini App.
- Mode peluncuran **Fullscreen** di @BotFather didukung. Di mode itu halaman berada di belakang status bar dan tombol Telegram, jadi
  bagian atas diberi strip sewarna latar. Jarak dari Telegram disalin ke `--mini-*`, karena `wire:navigate` menghapus atribut `style`
  di `<html>` tempat skrip Telegram menyimpannya.

## 7. Tata letak responsif

![Dua kolom di layar lebar](rancangan-mini-app/layar-lebar.png)

| Lebar | Tata letak |
| --- | --- |
| 320 sampai 699px | Satu kolom, satu layar pada satu waktu |
| 700 sampai 1023px | Satu kolom, isi paling lebar 680px di tengah; form To dan Cc berdampingan |
| Mulai 1024px | Daftar 380px di kiri, percakapan di kanan. Reply pindah ke dalam percakapan dan `MainButton` disembunyikan |

- Tinggi memakai `viewportStableHeight`, jarak tepi memakai `safeAreaInset` ditambah `contentSafeAreaInset`.
- Target sentuh minimal 44px dan teks kolom isian 16px, supaya iOS tidak memperbesar halaman.
- Kolom yang sedang diisi tetap terlihat di atas keyboard.
- Telegram Desktop membuka Mini App seukuran HP, jadi dua kolom baru muncul setelah diperbesar.

## 8. Implementasi

| Bagian | Yang dibuat |
| --- | --- |
| Route | Ada: `/miniapp` (pintu masuk, juga untuk menghubungkan akun), `/miniapp/inbox`, `/miniapp/inbox/{uuid}`, `/miniapp/new`, `/miniapp/mailboxes`, `/miniapp/mailboxes/{id}`, `/miniapp/files/…` |
| Masuk | `App\MiniApp\InitData` (tanda tangan dan umur), `AccountLinks` (kode dan pasangan), `TrustedDevices` (kode dua langkah per perangkat), `MiniApp` (menyala atau tidak, dan sesinya) |
| Middleware | `EnsureMiniAppSession` untuk `/miniapp/*`, `RefuseMiniAppSession` untuk `/dashboard/*` |
| Layar | `App\Livewire\Mini\{Start, Inbox, Thread, Compose, Mailboxes, Members}` |
| Dipakai bersama | Query daftar, membaca percakapan, aksi percakapan, balasan, dan email baru: trait `ListsThreads`, `ReadsThread`, `SortsThread`, `AnswersThread`, `ComposesMail`; anggota mailbox: `GrantsAccess` |
| JavaScript | `resources/js/mini.js`: jembatan ke `Telegram.WebApp`, hanya dimuat di `/miniapp` |

`telegram-web-app.js` harus dimuat dari `telegram.org` di `<head>`. Skrip itu hanya ada di layout Mini App, tidak di dashboard.

**Email baru.** `ReplyComposer::write()` membuat `mail_threads` dan baris `emails` dengan `mailbox_id` dan `inbox_mode` `new`.
Syaratnya `view_inbox`, `send_emails`, *Read and reply*, dan mailbox yang aktif, karena mailbox nonaktif tidak menerima jawaban.
Sebagian provider mengganti Message-ID, jadi email baru membawa penanda percakapan di `References`. Program email menyalinnya ke
jawaban, lalu `ThreadResolver` menemukannya lagi, hanya di dalam mailbox yang sama.

Folder **Sent** berisi semua percakapan yang pernah kita kirimi, kecuali yang ada di sampah. `mail_threads.sent_only` menandai yang
belum dijawab: percakapan itu tidak punya arsip, bintang, atau sampah, dan disimpan selama email masuk disimpan
(`inbound_retention_days`). Percakapan yang kita mulai tidak dihitung di median balasan pertama.

**Kirim lewat.** Email baru, balasan, dan terusan punya pilihan **Send via**: aturan routing, satu route, atau langsung satu provider.
Hanya untuk role dengan `send_emails`. Pesan yang gagal bisa dikirim lagi dari percakapannya dengan pilihan yang sama.

**Tautan notifikasi.** **Open in Telegram** hanya muncul kalau Mini App menyala dan bot punya Main Mini App saat Settings terakhir
disimpan. Pengelola tanpa `view_inbox` yang membukanya sampai di Mailboxes.

**Dua kolom.** Daftar di kiri adalah komponen `Mini\Inbox` yang dimuat hanya kalau terlihat, jadi HP tidak memuatnya. Folder dan
pencarian ikut di alamat percakapan. Pindah percakapan saat ada tulisan yang belum dikirim bertanya dulu.

**Lampiran.** Mengunggah memakai `<x-ui.attachments>`. Mengunduh memakai `downloadFile` (Bot API 8.0), yang mungkin tidak membawa
cookie. Karena itu alamatnya bertanda tangan, berlaku 5 menit, memuat ID user, dan memeriksa keanggotaan lagi saat dibuka.

**Database**

| Tabel | Kolom |
| --- | --- |
| `telegram_accounts` | `user_id` unik, `telegram_user_id` bigint unik, `bot_id`, `name`, `username`, `last_used_at` |
| `telegram_devices` | `user_id`, `token_hash`, `expires_at` |
| `settings` | `mini_app_enabled` (default mati), `mini_app_bot` (ID, username, dan status Main Mini App dari `getMe`) |

Kode penghubung dan `initData` yang sudah dipakai disimpan di cache, yang memakai database.

## 9. Risiko

| Risiko | Penanganan |
| --- | --- |
| HP atau sesi Telegram dicuri | Kode dua langkah per perangkat, **Disconnect** dari dashboard, akses terbatas pada Inbox |
| Token bot bocor | Data masuk tidak bisa dipalsukan (bagian 5). Pemegang token masih bisa mengganti tombol menu bot dengan halamannya sendiri, lalu dalam 5 menit memakai data masuk orang yang membukanya. Kode dua langkah menahan itu. Ganti token begitu diketahui bocor |
| Token diganti dengan bot milik orang lain | Setiap sambungan terikat pada ID bot. Bot lain tidak membuka sambungan lama |
| Kode penghubung bocor | Sekali pakai, 10 menit, dan ada email pemberitahuan |
| Dibujuk menghubungkan ke akun orang lain | Layar persetujuan menyebut nama kedua akun |
| Isi email berbahaya | Iframe sandbox dan pemblokiran gambar yang sama dengan dashboard |
| Salinan isi email di chat grup | Di luar Mini App: diatur per mailbox dengan *Include the text of the email* |
| Halaman dipasang di situs lain | `frame-ancestors 'none'` tetap berlaku, lihat keputusan 1 |

## 10. Tahapan

| Fase | Hasil | Selesai kalau |
| --- | --- | --- |
| 1 | Menghubungkan akun, masuk, daftar, dan membaca | User asli bisa membaca di Android, iOS, dan Desktop; orang tanpa hak ditolak |
| 2 | Balas, teruskan, lampiran, arsip, bintang, sampah | Balasan dari Telegram tampil di percakapan yang sama di dashboard |
| 3 | Email baru dan folder Sent, juga di dashboard | Jawaban atas email baru masuk ke percakapannya |
| 4 | Mailboxes, tautan di notifikasi, dua kolom | Notifikasi di grup membuka percakapan yang tepat |

Fase 1 perlu dicoba dulu di Telegram asli sebelum lanjut: cookie sesi di webview, `downloadFile`, dan Tiptap di iOS tidak bisa
dipastikan dari dokumentasi.

**Tes otomatis:** tanda tangan palsu, kedaluwarsa, dan dipakai ulang; setiap baris tabel di bagian 2; keanggotaan dicabut saat
halaman terbuka; sesi Mini App di `/dashboard/*`; kode penghubung dipakai dua kali.

## 11. Keputusan

Semua saran disetujui 2 Januari 2027.

| No. | Pertanyaan | Saran |
| --- | --- | --- |
| 1 | Perlu berjalan di Telegram Web (browser)? | Belum. Di sana halaman dipasang dalam iframe, sehingga perlu subdomain sendiri dengan aturan cookie dan `frame-ancestors` yang lebih longgar. Android, iOS, dan Desktop dulu |
| 2 | Seberapa sering kode dua langkah diminta? | Sekali per perangkat, diingat 30 hari |
| 3 | Siapa boleh menulis email baru? | Yang punya `send_emails` dan *Read and reply*. Membalas tetap cukup dengan *Read and reply* |
| 4 | Sejauh mana "manage" di Mini App? | Percakapan dan anggota mailbox. Menambah alamat, Telegram, dan Workers tetap di dashboard |

## 12. Yang perlu disiapkan

- Dashboard bisa dibuka dari internet lewat HTTPS, karena HP user yang memuat halamannya.
- Bot yang sama dengan bot notifikasi. Di @BotFather, aktifkan Main Mini App dengan alamat `https://<dashboard>/miniapp`.
- `APP_URL` di server berisi alamat HTTPS itu. Setelah Main Mini App aktif, nyalakan di Settings, bagian Telegram Mini App.

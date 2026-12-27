# Rancangan: Kontak, Template, dan Broadcast

Status: fase 0–5 **sudah jalan** (28 Nov 2026)
Target: mailroute (Laravel 13, Livewire 4, PostgreSQL, Tailwind 4)

| Yang sudah ada | Di mana |
| --- | --- |
| Validator alamat bersama | `app/Support/Address.php`, dipakai `EmailIntake` |
| Tabel kontak, list, import | `2026_11_27_000002_create_contact_tables.php` |
| Pembaca CSV/XLSX | `app/Contacts/ContactFileReader.php` + dua implementasi |
| Generator template ber-style | `app/Contacts/ContactTemplateWriter.php` |
| Impor background | `app/Jobs/ImportContactsJob.php` |
| Halaman kontak + impor | `app/Livewire/Contacts/{Index,Import}.php` |
| Unduhan template/ekspor/laporan | `app/Http/Controllers/ContactDownloadController.php` |
| Renderer variabel (bukan Blade) | `app/Broadcasts/TemplateRenderer.php` + `RenderedEmail` |
| Template + editor + preview | `app/Models/Template.php`, `app/Livewire/Templates/{Index,Edit}.php` |
| Broadcast + snapshot penerima | `app/Models/{Broadcast,BroadcastRecipient}.php`, `app/Broadcasts/BroadcastLauncher.php` |
| Dispatcher bertahap | `app/Jobs/DispatchBroadcastJob.php`, `php artisan broadcasts:tick` |
| Unsubscribe publik | `app/Http/Controllers/UnsubscribeController.php`, `resources/views/unsubscribe/*` |
| Halaman broadcast | `app/Livewire/Broadcasts/{Index,Wizard,Show}.php` |
| Tes | `tests/Unit/{AddressTest,ContactSpreadsheetTest,TemplateRendererTest}.php`, `tests/Feature/{ContactsTest,ContactImportTest,TemplatesTest,BroadcastTest,UnsubscribeTest,ContactsBulkTest,DemoSeederTest}.php` |

Deploy dev: `http://172.30.30.229:8090` (`mailroute-app.service`, worker: `mailroute-worker.service`).

## 1. Ringkasan

mailroute sekarang adalah *router* email: satu API kompatibel Resend di depan banyak provider, dengan
routing, kuota, failover, dan send log. Yang belum ada adalah sisi *pengirim massal*: daftar penerima,
template yang bisa dipersonalisasi, dan kampanye yang bisa dijalankan, dijeda, dan dipantau.

Rancangan ini menambah tiga blok di atas fondasi yang sudah ada:

1. **Kontak** — data penerima, dikelompokkan dalam list, bisa diimpor CSV.
2. **Template** — subjek + body HTML/teks dengan variabel dinamis per penerima.
3. **Broadcast** — kampanye yang mengambil snapshot penerima, merender template per kontak, lalu
   menitipkan pengiriman ke pipeline yang sudah ada (`EmailIntake` → `emails` → `SendEmailJob`).

Prinsip utama: **broadcast tidak membuat jalur pengiriman baru.** Setiap penerima menjadi satu baris
`emails` biasa, jadi routing rule, kuota provider, failover, circuit breaker, retry, send log, dan
`.eml` download otomatis berlaku tanpa perubahan.

## 2. Kondisi repo saat ini (yang dipakai ulang)

| Bagian | Lokasi | Relevansi |
| --- | --- | --- |
| Intake + validasi alamat | `app/Services/EmailIntake.php` | Dipakai ulang untuk membuat email broadcast (`normalize()` + `create()`). `MAX_RECIPIENTS = 50`, `validAddress()` masih `private`. |
| Job pengiriman | `app/Jobs/SendEmailJob.php` | Tidak diubah. Sudah menangani failover, kuota, retry, `waitForCapacity()` (maks 24 jam). |
| Kuota | `app/Routing/QuotaManager.php` | Pembatas riil kecepatan kirim per provider; dispatcher broadcast tidak perlu menduplikasi logika ini. |
| Model Email | `app/Models/Email.php` | `STATUSES = scheduled/queued/sending/sent/failed/canceled`, kolom `to/cc/bcc` jsonb, `tags` jsonb. |
| Settings | `app/Models/Setting.php` | `DEFAULTS` + tab di halaman Settings: tempat yang benar untuk setelan broadcast (bukan halaman baru). |
| Permission | `app/Auth/Permission.php` | Registry kemampuan; `Gate::before` di `AppServiceProvider` otomatis mengakomodasi key baru. |
| Routing web | `routes/web.php` | Grup `auth` + prefix `dashboard`, tiap halaman pakai `can:<permission>`. Ada juga redirect "landing page" per role. |
| Navigasi | `resources/views/layouts/app.blade.php` | Array `$sections` menentukan sidebar; halaman baru harus ditambahkan di sini. |
| Komponen UI | `resources/views/components/ui/*` | `card`, `page-header`, `modal`, `empty`, `badge`, `status`, `button`, `icon`, `toast`. Semua halaman baru wajib memakainya. |
| Preview email | `resources/views/components/email-body.blade.php` | iframe `sandbox` tanpa script — pola yang sama dipakai untuk preview template. |
| Ekspor CSV | `app/Http/Controllers/EmailDownloadController.php` | `safeCell()` mencegah formula injection; dipakai juga untuk ekspor kontak. |
| Test | `tests/Support/FakeDriverFactory.php` | Driver palsu; test broadcast tidak butuh provider nyata. |

Catatan teknis yang mempengaruhi desain:

- Tidak ada Redis. Queue lewat database (`jobs`), scheduler lewat cron `schedule:run`. Semua mekanisme
  broadcast harus tahan terhadap worker yang mati di tengah jalan.
- `emails.html` bertipe `longtext` (Postgres `text` + TOAST). Isi newsletter sangat repetitif sehingga
  kompresi TOAST menekan ukuran penyimpanan secara signifikan.
- Header custom sudah diteruskan ke keempat driver (`app/Mail/Drivers/*`), jadi `List-Unsubscribe`
  bisa dipasang tanpa mengubah driver.
- `upload_max_filesize` di server ini masih `2M`. Impor 10 MB akan gagal sebelum sampai ke validasi
  aplikasi, jadi nilai itu (dan `post_max_size`) harus dinaikkan — lihat 5.1.5.

### 2.1 Dependensi baru: OpenSpout

Satu paket untuk baca dan tulis spreadsheet:

```bash
composer require openspout/openspout:^4.33
```

Alasan memilih OpenSpout (dicek ke sumbernya, bukan asumsi):

- `openspout/openspout` **v4.33.0** mensyaratkan `php ~8.3` — cocok dengan `platform: 8.3.36` di
  `composer.json` repo ini. (v5 mensyaratkan PHP 8.4+, jadi **jangan** ambil v5.)
- Butuh `ext-dom`, `ext-filter`, `ext-libxml`, `ext-xmlreader`, `ext-zip`, `ext-fileinfo` — semuanya
  sudah terpasang di server ini dan aman untuk cPanel.
- Reader berbasis XMLReader (streaming): memori datar walau 50.000 baris, penting karena repo ini
  juga menyasar shared hosting dengan `memory_limit` kecil.
- Writer punya yang dibutuhkan template ber-style: `Style` (font, background, border, alignment, wrap,
  number format), style per sel (`Cell::fromValue($v, $style)`), `ColumnWidth`, `SheetView::setFreezeRow()`,
  dan `AutoFilter`.

Yang **tidak** disediakan OpenSpout: data validation (dropdown) dan cell comment. Ini memengaruhi
desain template — lihat 5.1.3.

Alternatif yang ditolak:

| Opsi | Kenapa ditolak |
| --- | --- |
| `phpoffice/phpspreadsheet` (5.12) | Bisa dropdown + comment, tapi menambah ~8 paket dan mewajibkan `ext-gd`; memuat seluruh file ke memori (`Cell` object per sel, ~1 TB bukan, tapi ~1 KB/sel) sehingga 50.000 × 4 sel bisa menggigit 300–400 MB. Berat untuk cPanel. |
| `maatwebsite/excel` | Pembungkus PhpSpreadsheet; menambah lapisan yang tidak dibutuhkan untuk dua tabel sederhana. |
| Parse XLSX sendiri pakai `ZipArchive` + `SimpleXML` | Mengulang pekerjaan yang sudah ada, dan harus menangani shared strings, inline strings, tipe sel, dan `styles.xml` sendiri. |
| Hanya CSV | User minta XLSX; CSV tetap didukung karena gratis (reader yang sama). |

XLSX **tidak** dievaluasi formulanya: OpenSpout membaca nilai tersimpan (cached value), bukan menghitung
ulang. Ini juga alasan keamanan (lihat 8.2).

## 3. Keputusan desain

| Keputusan | Alasan | Alternatif yang ditolak |
| --- | --- | --- |
| Satu penerima = satu baris `emails` | Send log, drawer, `.eml`, retry, failover, kuota semuanya sudah per-email. Nol duplikasi logika kirim. | Mengirim satu email dengan 10.000 alamat di `bcc` — dilarang provider, merusak privasi, dan tidak bisa dilacak per penerima. |
| Isi dirender **saat enqueue**, disimpan di `emails.html/text` | Riwayat tidak berubah walau template diedit setelahnya; retry mengirim isi yang sama; audit valid. | Render saat job berjalan — isi berubah kalau template diedit, dan preview di send log kosong. |
| Penerima di-snapshot ke tabel `broadcast_recipients` | Pause/resume/progress/cancel butuh daftar tetap; perubahan list setelah launch tidak mengubah kampanye yang sedang jalan. | Query kontak langsung saat kirim — hasil berubah di tengah kampanye, progress sulit dihitung. |
| Dispatcher meneteskan email (window + opsional per-menit) | Membatasi jumlah job di queue, memberi ruang pause/cancel, menghindari 50.000 job sekaligus. | Enqueue semua di awal — queue banjir, provider kena limit, pause tidak efektif. |
| Status penerima **direkonsiliasi** dari tabel `emails` | `SendEmailJob` tidak perlu diubah; tahan terhadap worker mati (job hilang tidak membuat penerima macet "queued"). | Menambah callback di dalam `SendEmailJob` — mengubah jalur kritis yang sudah stabil, dan tetap tidak menangani job yang hilang. |
| Template dirender dengan replacer sendiri, **bukan Blade** | Template berasal dari user; `Blade::render()` membuka `@php`, `@include`, dan eksekusi kode. | `Blade::render()` — eksekusi kode arbitrer dari editor. |
| Token unsubscribe acak di database | Tetap valid walau `APP_KEY` dirotasi; tidak bisa ditebak/di-enumerasi. | Signed URL Laravel — rusak total saat `APP_KEY` berganti. |
| Nama entitas netral kanal (`contacts`, `templates`, `broadcasts`, `broadcast_recipients`) + kolom `channel` default `email` | Menambah SMS/WhatsApp nanti tidak perlu migrasi ulang tabel inti. | Tabel `email_contacts`/`email_broadcasts` — migrasi besar begitu ada kanal kedua. |
| Pembacaan CSV dan XLSX lewat satu interface `ContactFileReader` | Job impor tidak peduli format; behavior dua format diuji dengan skenario yang sama. | Dua alur terpisah — cepat ditulis, tapi gampang menyimpang (validasi, dedupe, counter beda). |
| Template XLSX digenerate per request, bukan file binary di repo | Selalu ikut kode terbaru (kolom baru, teks petunjuk baru), tidak ada cache yang perlu di-invalidate, tidak ada binary di git. | Menyimpan `.xlsx` di `docs/` — menua diam-diam dan harus di-generate manual tiap ubah format. |
| "Dropdown" diganti sheet Petunjuk + validasi server | OpenSpout v4 tidak punya data validation; validasi di Excel juga tidak mengikat (user bisa paste). | Ganti ke PhpSpreadsheet hanya demi dropdown — menambah `ext-gd` dan memori besar untuk keuntungan kecil. |

### 3.1 Kesiapan multi-kanal (tanpa over-engineering)

Yang disiapkan sekarang hanya bentuknya:

- `broadcast_recipients.channel` (default `email`) + `address` (snapshot alamat pada kanal tersebut).
- `templates.channel` (default `email`).
- `contacts.email` tetap kolom langsung untuk v1. Kalau nanti butuh nomor telepon, tambah
  `contact_channels(contact_id, channel, address, verified_at)` dan pindahkan `email` ke sana —
  `broadcasts`, `broadcast_recipients`, dan `templates` tidak perlu berubah.

## 4. Skema data

Satu migration baru: `database/migrations/2026_12_01_000001_create_broadcast_tables.php`
(plus satu migration kecil untuk kolom di `emails`).

```php
Schema::create('contact_lists', function (Blueprint $table) {
    $table->id();
    $table->string('name')->unique();
    $table->string('description')->nullable();
    $table->timestamps();
});

Schema::create('contacts', function (Blueprint $table) {
    $table->id();
    // Selalu disimpan lowercase (mutator Contact::setEmailAttribute), jadi unique biasa sudah cukup.
    $table->string('email', 320)->unique();
    $table->string('name')->nullable();
    $table->string('status', 12)->default('subscribed');   // subscribed | unsubscribed | bounced
    $table->jsonb('custom')->nullable();                   // kolom bebas dari CSV: company, kota, plan, ...
    $table->string('token', 40)->unique();                 // token unsubscribe
    $table->string('source', 20)->default('manual');       // manual | import | api
    $table->timestamp('subscribed_at')->nullable();
    $table->timestamp('unsubscribed_at')->nullable();
    $table->timestamps();

    $table->index('status');
});

// Pertahanan tambahan kalau ada baris yang lolos tanpa normalisasi (mis. impor manual ke DB).
// Blueprint tidak bisa membuat functional index, jadi lewat statement mentah.
DB::statement('create unique index contacts_email_lower_unique on contacts (lower(email))');

Schema::create('contact_list_contact', function (Blueprint $table) {
    $table->foreignId('contact_list_id')->constrained()->cascadeOnDelete();
    $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
    $table->timestamp('added_at')->useCurrent();
    $table->primary(['contact_list_id', 'contact_id']);
});

Schema::create('templates', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->string('channel', 20)->default('email');
    $table->string('subject', 998)->nullable();
    $table->longText('html')->nullable();
    $table->longText('text')->nullable();
    $table->jsonb('variables')->nullable();   // cache variabel yang dipakai, untuk validasi cepat
    $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
    $table->timestamps();
    $table->index('name');
});

Schema::create('broadcasts', function (Blueprint $table) {
    $table->uuid('id')->primary();
    $table->string('name');
    $table->string('status', 12)->default('draft'); // draft|scheduled|running|paused|completed|canceled
    $table->string('channel', 20)->default('email');

    // Isi: dari template atau ditulis langsung (snapshot supaya aman dari edit template)
    $table->foreignId('template_id')->nullable()->constrained()->nullOnDelete();
    $table->string('subject', 998);
    $table->longText('html')->nullable();
    $table->longText('text')->nullable();

    // Audiens
    $table->foreignId('contact_list_id')->nullable()->constrained()->nullOnDelete();
    $table->jsonb('audience_filter')->nullable();  // {"include_tags":["plan:pro"],"exclude_status":["unsubscribed"]}

    // Pengiriman
    $table->string('from', 320);
    $table->jsonb('reply_to')->nullable();
    $table->string('route')->nullable();           // diisi ke Email::forced_route
    $table->jsonb('tags')->nullable();             // tag tambahan pada setiap email
    $table->unsignedInteger('per_minute')->nullable(); // null = secepat kapasitas provider
    $table->unsignedInteger('window')->default(300);   // maksimal email "in flight" per broadcast
    $table->timestamp('scheduled_at')->nullable();
    $table->timestamp('started_at')->nullable();
    $table->timestamp('finished_at')->nullable();

    // Counter (cache dari broadcast_recipients, bukan sumber kebenaran)
    $table->unsignedInteger('total')->default(0);
    $table->unsignedInteger('sent')->default(0);
    $table->unsignedInteger('failed')->default(0);
    $table->unsignedInteger('skipped')->default(0);

    $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
    $table->timestamps();
    $table->index(['status', 'scheduled_at']);
});

Schema::create('broadcast_recipients', function (Blueprint $table) {
    $table->id();
    $table->foreignUuid('broadcast_id')->constrained()->cascadeOnDelete();
    $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
    $table->string('channel', 20)->default('email');
    $table->string('address', 320);                 // snapshot alamat saat broadcast dibuat
    $table->string('name')->nullable();             // snapshot nama
    $table->jsonb('data')->nullable();              // snapshot custom field untuk render
    $table->string('status', 12)->default('pending'); // pending|queued|sent|failed|skipped|canceled
    $table->foreignUuid('email_id')->nullable()->constrained('emails')->nullOnDelete();
    $table->text('error')->nullable();
    $table->timestamp('queued_at')->nullable();
    $table->timestamp('settled_at')->nullable();
    $table->timestamps();

    $table->unique(['broadcast_id', 'address']);
    $table->index(['broadcast_id', 'status']);    // inti dari dispatcher + rekonsiliasi
});

Schema::create('contact_imports', function (Blueprint $table) {
    $table->id();
    $table->string('filename');
    $table->string('original_filename');
    $table->string('format', 10);                    // csv | xlsx
    $table->string('sheet')->nullable();             // nama sheet XLSX yang dipakai
    $table->foreignId('contact_list_id')->nullable()->constrained()->nullOnDelete();
    $table->jsonb('mapping')->nullable();            // {"email":"Email","name":"Nama","custom":{"company":"PT"}}
    $table->string('status', 12)->default('pending'); // pending|running|completed|failed
    $table->unsignedInteger('total_rows')->default(0);
    $table->unsignedInteger('created')->default(0);
    $table->unsignedInteger('updated')->default(0);
    $table->unsignedInteger('skipped')->default(0);
    $table->unsignedInteger('failed_rows')->default(0);
    $table->jsonb('errors')->nullable();             // maksimal 100 baris: {row, value, reason}
    $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
    $table->timestamps();
});
```

Perubahan pada tabel yang sudah ada:

```php
Schema::table('emails', function (Blueprint $table) {
    $table->foreignUuid('broadcast_id')->nullable()->constrained()->nullOnDelete();
    $table->index('broadcast_id');
});
```

> `nullOnDelete` dipilih supaya menghapus broadcast tidak menghapus riwayat email yang sudah terkirim
> (send log tetap utuh, hanya kehilangan tautan ke kampanye).

### 4.1 Model

| Model | Relasi | Catatan |
| --- | --- | --- |
| `Contact` | `belongsToMany(ContactList::class)` | `boot()` membuat `token` saat create; scope `subscribed()`. |
| `ContactList` | `belongsToMany(Contact::class)` | `contacts_count` via `withCount`. |
| `Template` | `hasMany(Broadcast::class)` | Variabel dihitung ulang saat save. |
| `Broadcast` | `hasMany(BroadcastRecipient::class)`, `belongsTo(Template::class)` | `const STATUSES`, `isRunnable()`, `progressPercent()`. |
| `BroadcastRecipient` | `belongsTo(Broadcast::class)`, `belongsTo(Email::class)` | `const STATUSES`. |
| `ContactImport` | — | Menyimpan hasil dan error per baris. |

`Contact::booted()` mengisi `token` (`Str::random(40)`) dan `subscribed_at`; normalisasi email
(trim + lowercase) lewat mutator, supaya unique index `lower(email)` tidak pernah bentrok karena
beda kapitalisasi.

## 5. Alur kerja

### 5.1 Impor kontak (CSV & XLSX)

```
unduh template (opsional) → upload .xlsx/.csv → baca header → pilih sheet (kalau XLSX)
   → pilih mapping kolom → ImportContactsJob → normalisasi + validasi per baris
   → upsert kontak → lampirkan ke list → simpan laporan
```

#### 5.1.1 Format yang diterima

| Ekstensi | Reader | Catatan |
| --- | --- | --- |
| `.xlsx` | `OpenSpout\Reader\XLSX\Reader` | Format utama. Sheet pertama yang dipakai, atau sheet yang dipilih user. |
| `.csv` | `OpenSpout\Reader\CSV\Reader` | Delimiter **tidak** auto-detect di OpenSpout v4 (`Options::$FIELD_DELIMITER` default `,`), jadi kita hitung sendiri `,` / `;` / `\|` / tab pada baris pertama lalu set opsi itu. `SHOULD_PRESERVE_EMPTY_ROWS = false` (default) membuang baris kosong. |
| `.xls` (BIFF lama) | — | Ditolak dengan pesan jelas: "Simpan ulang sebagai .xlsx (Excel: File → Save As → Excel Workbook)". |
| `.ods` | — | Tidak masuk v1. Menambahkannya cuma satu kelas reader lain, tapi belum diminta. |

Dua reader dibungkus satu kontrak supaya job impor tidak peduli formatnya:

```php
namespace App\Contacts;

interface ContactFileReader
{
    /** @return list<string> header baris pertama */
    public function headers(): array;

    /** @return iterable<list<mixed>> baris data (header sudah dilewati) */
    public function rows(): iterable;

    /** @return list<string> nama sheet (kosong untuk CSV) */
    public function sheets(): array;

    public function useSheet(string $name): void;
}
```

`CsvContactReader` dan `XlsxContactReader` mengimplementasikan ini. `ContactFileReader::make($path, $format)`
memilih implementasi. Semua pemakaian `OpenSpout` terkumpul di dua kelas ini — kalau nanti pustakanya
diganti, blast radius-nya kecil.

#### 5.1.2 Alur

1. **Upload.** `Livewire\Contacts\Import` dengan `WithFileUploads`. Validasi: ekstensi `xlsx,csv`, maks
   10 MB. MIME tidak bisa dipercaya (browser mengirim `application/zip` atau `octet-stream` untuk xlsx),
   jadi yang diperiksa: ekstensi + signature `PK\x03\x04` + keberadaan entri `[Content_Types].xml` dan
   `xl/workbook.xml` di dalam zip. CSV diperiksa bukan-biner. File disimpan ke
   `storage/app/imports/{uuid}.{ext}`, baris `contact_imports` dibuat (`pending`).
2. **Header & sheet.** Baris pertama = header. Untuk XLSX dengan lebih dari satu sheet, user memilih
   sheet (default sheet pertama; sheet bernama "Petunjuk" dilewati otomatis). Buang BOM, `trim`, dan
   header kosong; header duplikat diberi suffix `_2`.
3. **Mapping.** UI menampilkan kolom file dan dropdown: mana `email`, mana `name`, sisanya otomatis ke
   `custom` dengan key slug header (`Company Name` → `company_name`). Kolom email wajib; kalau tidak ada,
   tombol Proses nonaktif dan alasannya ditampilkan.
4. **Deteksi baris contoh.** Baris yang alamatnya berdomain `contoh.test` (alamat di template unduhan)
   otomatis dilewati dan dihitung `skipped` dengan alasan "baris contoh template" — supaya orang yang
   lupa menghapus baris contoh tidak mengimpor alamat karangan.
5. **Proses.** `ImportContactsJob` membaca per 500 baris (streaming, bukan load semua):
   - trim + lowercase untuk email, validasi dengan validator alamat bersama (5.2);
   - baris tidak valid → `errors` (maksimal 100 contoh, sisanya dihitung di `failed_rows`);
   - `upsert` berdasarkan `email`: baru → `created`; sudah ada → `updated` kalau opsi "perbarui data
     yang ada" dicentang, kalau tidak → `skipped`;
   - lampirkan ke `contact_list_contact` dengan `insertOrIgnore`;
   - update counter di `contact_imports` tiap chunk (progress bar `wire:poll.3s`).
6. **Selesai.** File dihapus, status `completed`, ringkasan (dibuat / diperbarui / dilewati / gagal) +
   tombol unduh laporan error CSV (pakai `EmailDownloadController::safeCell()`).

#### 5.1.3 Template XLSX siap unduh

Tombol **"Unduh template"** di halaman impor, di sebelah input file. Ini bagian yang paling menentukan
apakah impor terasa mudah atau tidak, jadi dibuat ber-style, bukan sekadar header kosong.

Route (di grup `auth` + `dashboard`, permission `manage_contacts`):

```php
Route::get('/contacts/import/template', [ContactDownloadController::class, 'download'])
    ->name('contacts.template')->middleware('can:manage_contacts');
```

Controller menulis file ke `storage/app/tmp/` lalu `response()->download(...)->deleteFileAfterSend(true)`
dengan nama `mailroute-kontak-template.xlsx`. File kecil (~15 KB), jadi dibuat per request tanpa cache.

**Sheet 1 — "Kontak"**

| Kolom | Header di template | Isi | Wajib |
| --- | --- | --- | --- |
| `email` | `email *` | alamat email, satu per baris | ya |
| `name` | `name` | nama penerima, dipakai `{{ name }}` | tidak |
| `company` | `company` | contoh kolom bebas → jadi `custom.company` | tidak |
| `phone` | `phone` | contoh kolom bebas yang harus berformat teks | tidak |

Header dinormalisasi saat dibaca: lowercase, `*` dan spasi dibuang, jadi `email *` tetap dikenali sebagai
`email` dan user bebas menambah tanda bintang pada kolom yang dia anggap wajib.

Style yang dipakai (pakai warna token aplikasi, bukan warna acak):

| Elemen | Style |
| --- | --- |
| Baris header | background `0F172A` (token `--c-ink`), teks putih bold 11pt, tinggi baris 24px (`Row::setHeight`), border bawah `334155`, vertical center |
| Penanda wajib | sel `email *` diberi warna font `FCA5A5` supaya langsung kelihatan |
| Banner (baris 1, merge A1:D1) | background `E8F1FF` (token `--c-accent-soft`), teks `0F62E0` italic 10pt, wrap |
| Baris contoh (5 baris) | italic, font `64748B` (token `--c-muted`), background `F8FAFC` (token `--c-canvas`), sel telepon monospace |
| Freeze | `SheetView::setFreezeRow(2)` — header tetap terlihat saat scroll (harus diset **sebelum** `addRow`) |
| Autofilter | `new AutoFilter(0, 1, 3, 1)` — A1:D1 (kolom 0-indexed, baris 1-indexed) |
| Lebar kolom | email 38, name 28, company 28, phone 20 (`Sheet::setColumnWidth`) |
| Grid | tampil normal (bukan `setShowGridLines(false)`) supaya terasa seperti Excel biasa |

Header dikenali sebagai baris pertama yang punya **dua sel terisi atau lebih**, jadi banner di baris 1
tidak pernah dianggap header; kalau file user tidak punya banner, baris 1 langsung jadi header.

Isi baris contoh (sengaja domain `.test`, dan importer melewatinya):

```
raka@contoh.test   | Raka Pratama    | Lumen Nusantara | 081234567890
sinta@contoh.test  | Sinta Wulandari | Lumen Nusantara | 081298765432
budi@contoh.test   | Budi Santoso    | Studio Reka     | 081211112222
dewi@contoh.test   | Dewi Lestari    | Karya Digital   | 081233334444
rian@contoh.test   | Rian Pratama    | Karya Digital   | 081255556666
```

**Sheet 2 — "Petunjuk"** (dibuka otomatis kalau sheet 1 kosong)

Ditulis sebagai baris-baris teks dengan `setShouldWrapText()`, lebar kolom A = 100, judul 16pt bold
warna ink. Isinya:

- kolom wajib: `email`; sisanya opsional dan otomatis jadi variabel `{{ nama_kolom }}`;
- maksimal 50.000 baris dan 10 MB per file;
- hapus baris contoh sebelum mengunggah (atau biarkan — baris `@contoh.test` dilewati otomatis);
- format kolom nomor telepon sebagai **Text** supaya tidak jadi `8.123E+11`, atau awali dengan `'`;
- satu alamat hanya disimpan sekali; duplikat di dalam file dilewati, duplikat di database diperbarui
  kalau opsi "perbarui" dicentang;
- alamat tidak valid dilaporkan di ringkasan, bukan menggagalkan seluruh file;
- daftar variabel yang bisa dipakai di template: `{{ email }}`, `{{ name }}`, `{{ custom.company }}`,
  `{{ unsubscribe_url }}`;
- catatan: status `unsubscribed` hanya bisa lewat tautan unsubscribe, tidak lewat kolom di file.

Karena OpenSpout tidak punya data validation, "dropdown" diganti daftar nilai yang sah di sheet
Petunjuk. Validasi sebenarnya tetap di server, jadi tidak ada yang bisa lolos hanya karena Excel.

Alternatif tetap disediakan: tautan kecil **"atau unduh CSV"** untuk user yang pakai Google Sheets /
Numbers dan tidak mau repot dengan XLSX.

#### 5.1.4 Nilai sel yang perlu penanganan khusus

| Kasus | Perlakuan |
| --- | --- |
| Angka bulat besar (NIK, nomor telepon) | `NumericCell` → kalau `fmod($v, 1) === 0.0`, tulis `sprintf('%.0f', $v)`; jangan lewat `(string)` float yang bisa jadi notasi ilmiah. |
| Sel tanggal | OpenSpout mengembalikan `DateTimeImmutable`; format `Y-m-d` saat masuk `custom`. |
| Sel formula | Dibaca nilai cache-nya, tidak dihitung. Kalau kosong (file dibuat program tanpa pernah dibuka Excel), baris dilaporkan "sel formula tanpa nilai" alih-alih diam-diam kosong. |
| Sel kosong / `null` | Jadi string kosong, tidak masuk `custom` (biar `jsonb` tidak penuh key kosong). |
| Teks sangat panjang | Dipotong 1000 karakter per nilai `custom`. |
| Whitespace / NBSP | `trim()` + ganti `\u{00A0}` jadi spasi sebelum validasi email. |

#### 5.1.5 Batas dan pesan error

| Batas | Nilai | Kalau dilanggar |
| --- | --- | --- |
| Ukuran file | 10 MB | Ditolak sebelum disimpan, pesan menyebut ukuran sebenarnya. |
| Baris | 50.000 | Impor berhenti, `failed`, pesan "pecah file menjadi beberapa bagian". |
| Kolom | 30 | Kolom ke-31 dan seterusnya diabaikan, dicatat di laporan. |
| Baris error dicatat | 100 | Sisanya hanya dihitung. |
| `php.ini` | `upload_max_filesize` & `post_max_size` ≥ 12M | Kalau masih 2M, Livewire gagal sebelum validasi. Halaman impor menampilkan peringatan dari `ini_get()` + saran nilai, bukan error misterius. |

Untuk 50.000 baris, `ImportContactsJob` tetap satu job (streaming, ~1–3 menit). Kalau nanti perlu lebih
besar, jalankan beberapa job per rentang baris — struktur tabel sudah mendukung karena counter di-update
inkremental.

### 5.2 Validator alamat bersama (refactor kecil)

`EmailIntake::validAddress()` sekarang `private`. Perlu diekstrak menjadi
`App\Support\Address` (`isValid(string): bool`, `normalize(string): string`, `domainOf(string): string`)
lalu dipakai oleh `EmailIntake`, `Contact`, importer, dan wizard broadcast. Ini refactor murni tanpa
perubahan perilaku — kandidat pertama di fase 0.

### 5.3 Template dan variabel

> Sudah diimplementasikan: `app/Broadcasts/TemplateRenderer.php`, `RenderedEmail`, dan editor di
> `/dashboard/templates`. Editor mengisi preview dengan data contoh (Raka Pratama / Lumen Nusantara), dan
> variabel kustom yang benar-benar ada di tabel kontak ditawarkan sebagai tombol sisip.
>
> Daftar kolom kustom diambil dari `app/Broadcasts/ContactFields.php` (cache 60 detik) dan cache-nya
> dibuang setiap kontak disimpan/dihapus serta setiap impor selesai, jadi kolom baru langsung muncul
> sebagai tombol tanpa menunggu TTL. Wizard broadcast memakai picker yang sama (tombol Subjek/HTML/Teks);
> nilainya diisi dari data kontak saat dikirim, bukan diketik di template.

Sintaks: `{{ nama }}`, boleh ada spasi. Key yang dikenal:

| Variabel | Sumber |
| --- | --- |
| `email` | `Contact::email` |
| `name` | `Contact::name` (kosong → fallback ke bagian lokal alamat) |
| `unsubscribe_url` | URL bertanda tangan berisi token kontak |
| `broadcast_name` | `Broadcast::name` |
| `custom.<key>` | `Contact::custom['<key>']`, mis. `{{ custom.company }}` |
| *key lain* | `Contact::custom['<key>']` juga boleh langsung (`{{ company }}`) |

Renderer: `app/Broadcasts/TemplateRenderer.php`

```php
final class TemplateRenderer
{
    public function render(string $subject, ?string $html, ?string $text, array $data): RenderedEmail;

    /** @return list<string> variabel yang dipakai */
    public function variables(string $content): array;
}
```

Aturan yang mengikat:

- **Bukan Blade.** Implementasi: satu `preg_replace_callback('/\{\{\s*([a-z0-9_.]+)\s*\}\}/i', ...)`.
  Tidak ada evaluasi PHP/Blade dari isi template.
- **Escape per kanal.** Body HTML: `htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`.
  Body teks: apa adanya. Ini mencegah data kontak (mis. `name` berisi `<img onerror=...>`) masuk mentah
  ke HTML.
- **Subjek: buang CR/LF.** `preg_replace('/[\r\n]+/', ' ', $value)` — mencegah header injection lewat
  `{{ name }}` yang berisi newline.
- **Variabel tidak dikenal** → string kosong, dan dilaporkan sebagai warning saat save/preview.
- Panjang hasil subjek dipotong ke 998 karakter (batas kolom `emails.subject`).

### 5.4 Render saat enqueue

Untuk setiap penerima, satu `Email` dibuat lewat `EmailIntake`:

```php
$vars = [
    'email' => $recipient->address,
    'name' => $recipient->name ?: strstr($recipient->address, '@', true),
    'broadcast_name' => $broadcast->name,
    'unsubscribe_url' => route('unsubscribe.show', $recipient->contact->token),
] + ($recipient->data ?? []);

$rendered = $renderer->render($broadcast->subject, $broadcast->html, $broadcast->text, $vars);

$payload = $intake->normalize([
    'from'    => $broadcast->from,
    'to'      => [$recipient->address],
    'reply_to'=> $broadcast->reply_to,
    'subject' => $rendered->subject,
    'html'    => $rendered->html,
    'text'    => $rendered->text,
    'headers' => ['List-Unsubscribe' => "<{$vars['unsubscribe_url']}>",
                  'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'],
    'tags'    => array_merge([['name' => 'broadcast', 'value' => (string) $broadcast->id]], $broadcast->tags ?? []),
]);

$email = $intake->create($payload, null, null, $broadcast->route);
$email->forceFill(['broadcast_id' => $broadcast->id])->save();
```

Kenapa lewat `EmailIntake`: validasi, idempotensi, penyimpanan, dan `dispatch()` tetap satu pintu.
`route` masuk sebagai `forced_route` sehingga `X-Route` semantics ikut berlaku untuk broadcast — sudah
didukung `EmailRouter::ruleFor()`.

Tag `broadcast:<id>` otomatis memungkinkan routing rule baru ("semua broadcast lewat provider X")
tanpa perubahan di `EmailRouter` — `tagMatches()` sudah menangani format `nama:nilai`.

### 5.5 Dispatcher (meneteskan email)

`app/Jobs/DispatchBroadcastJob.php`

```
handle():
  broadcast = Broadcast::find(id)             ; return kalau status bukan running
  reconcile(broadcast)                        ; lihat 5.6
  kalau per_minute terpasang:
      terpakai = recipients.queued_at dalam 60 detik terakhir
      kuota_tick = max(0, per_minute - terpakai)
  else kuota_tick = PHP_INT_MAX
  in_flight = recipients where status in (queued)       // window
  jatah = min(window - in_flight, kuota_tick, BATCH_MAX=200)
  kalau jatah <= 0 : return
  ambil jatah penerima pending (order id) dengan FOR UPDATE SKIP LOCKED, tandai queued, queued_at=now
  untuk tiap penerima: render + EmailIntake::create + dispatch SendEmailJob
  kalau masih ada penerima open (pending/queued) dan status masih running:
      delay 30 detik kalau masih ada pending (isi ulang window)
      delay 120 detik kalau semua sudah di antrean (hanya menunggu hasil email)
```

Pemicu:

- saat broadcast dijalankan / di-resume (`Broadcast::start()` / `resume()`);
- `php artisan broadcasts:tick` setiap menit dari scheduler (jaring pengaman kalau job hilang).

`broadcasts:tick` mengikuti pola `routes/console.php` yang sudah ada:

```php
Artisan::command('broadcasts:tick', function () {
    Broadcast::where('status', 'running')->pluck('id')
        ->each(fn ($id) => DispatchBroadcastJob::dispatch($id));
})->purpose('Top up the email queue for running broadcasts');

Schedule::command('broadcasts:tick')->everyMinute()->withoutOverlapping();
```

Kenapa `FOR UPDATE SKIP LOCKED` + window: dispatcher bisa berjalan paralel (job ganda, tick bersamaan)
tanpa mengirim penerima yang sama dua kali. Baris yang sudah dipegang satu proses dilewati proses lain.

### 5.6 Rekonsiliasi status (tanpa mengubah SendEmailJob)

Karena sumber kebenaran hasil kirim adalah `emails.status`, dispatcher melakukan satu query ringan per
tick:

```sql
UPDATE broadcast_recipients r
SET status = CASE e.status
        WHEN 'sent' THEN 'sent'
        WHEN 'failed' THEN 'failed'
        WHEN 'canceled' THEN 'canceled'
        ELSE r.status END,
    error = COALESCE(e.failed_reason, r.error),
    settled_at = now()
FROM emails e
WHERE r.email_id = e.id
  AND r.status = 'queued'
  AND e.status IN ('sent', 'failed', 'canceled');
```

Setelah itu counter `broadcasts.sent/failed/skipped` dihitung ulang untuk broadcast tersebut
(`SELECT status, count(*) ... GROUP BY status`), bukan increment satu-satu — lebih tahan terhadap
race condition. Index `(broadcast_id, status)` membuat ini murah.

Konsekuensi yang harus diterima: status di layar tertinggal paling lama ~1 menit. Kalau butuh realtime,
halaman detail broadcast memakai `wire:poll.10s` dan rekonsiliasi bisa dipanggil juga saat render detail.

### 5.7 Pause, resume, cancel

| Aksi | Efek |
| --- | --- |
| Pause | `status = paused`. Dispatcher berhenti menambah. Email yang sudah masuk queue **tetap terkirim** (ditulis jelas di UI). |
| Resume | `status = running` + dispatch dispatcher. |
| Cancel | `status = canceled`; semua `broadcast_recipients` yang masih `pending` → `canceled`; email yang sudah `queued`/`scheduled` di-set `canceled` (kecuali yang sudah `sending`/`sent`). |
| Delete | Hanya untuk `draft`/`completed`/`canceled`. Email terkirim tetap ada (`broadcast_id` jadi null). |

### 5.8 Unsubscribe

Rute publik (di luar grup `auth`):

```php
Route::get('/u/{token}',  [UnsubscribeController::class, 'show'])->name('unsubscribe.show');
Route::post('/u/{token}', [UnsubscribeController::class, 'confirm'])->name('unsubscribe.confirm');
```

- `GET` hanya menampilkan konfirmasi — scanner email (Outlook Safe Links, antivirus) sering membuka
  semua tautan, jadi unsubscribe tidak boleh terjadi karena `GET`.
- `POST` mengeset `contacts.status = unsubscribed`, `unsubscribed_at = now()`, lalu menampilkan halaman
  sukses. Dispatcher juga memeriksa ulang status kontak saat refill, jadi kontak yang berhenti di tengah
  kampanye langsung dilewati.
- Untuk one-click RFC 8058 (`List-Unsubscribe-Post`), `POST` harus menerima body
  `List-Unsubscribe=One-Click` tanpa CSRF. Tambahkan di `bootstrap/app.php`:
  `$middleware->validateCsrfTokens(except: ['u/*']);`
- Contoh halaman: layout `guest`, kartu di tengah, tanpa JavaScript, tombol "Unsubscribe" + "Keep
  receiving".

### 5.9 Footer dan kepatuhan

- Kalau body HTML **tidak** mengandung `{{ unsubscribe_url }}`, renderer menambahkan footer otomatis:
  satu baris kecil berisi `broadcast_footer` (setting, mis. alamat badan usaha) + tautan unsubscribe.
- Kalau template sudah memuat variabelnya, footer tidak ditambahkan (penulis dianggap sudah mengatur).
- Wizard menampilkan peringatan kalau template tidak punya variabel unsubscribe **dan** footer setting
  kosong.
- Header `List-Unsubscribe` + `List-Unsubscribe-Post` selalu ditambahkan untuk email broadcast.

## 6. Setelan baru (diperluas di `Setting::DEFAULTS`, bukan halaman baru)

| Key | Default | Dipakai |
| --- | --- | --- |
| `broadcast_window` | `300` | Banyak email yang boleh "in flight" per broadcast. |
| `broadcast_per_minute` | `null` | Batas global enqueue per menit (null = secepat kapasitas provider). |
| `broadcast_footer` | `null` | Baris legal/alamat di footer otomatis. |
| `contact_retention_days` | `null` | Opsional: hapus kontak `unsubscribed` setelah N hari (null = simpan). |

Tab "Broadcast" ditambahkan di `resources/views/livewire/settings.blade.php` mengikuti pola tab yang
sudah ada (form + tombol Save + toast).

## 7. UI / navigasi

Sidebar (`resources/views/layouts/app.blade.php`, array `$sections`) mendapat satu grup baru setelah
"Delivery":

```php
'Audience' => [
    ['contacts',   'Contacts',   'users',    'view_contacts'],
    ['templates',  'Templates',  'mail',     'manage_templates'],
    ['broadcasts', 'Broadcasts', 'send',     'view_broadcasts'],
],
```

### 7.1 Halaman

| Route | Komponen | Isi |
| --- | --- | --- |
| `/dashboard/contacts` | `Livewire\Contacts\Index` | Tabel kontak dengan filter seperti halaman Emails (cari, list, rentang waktu), dialog kontak (email, nama, list, repeater kolom kustom), dialog **Lists** untuk membuat/melihat/menghapus grup, aksi massal (tambah ke list, unsubscribe, hapus), toggle unsubscribe, Import & Export CSV. |
| `/dashboard/contacts/import` | `Livewire\Contacts\Import` | Upload `.xlsx`/`.csv`, tombol **Unduh template** + **Unduh CSV**, pilih sheet, mapping kolom, proses, ringkasan. |
| `GET /dashboard/contacts/import/template` | `ContactDownloadController::templateXlsx` | Menghasilkan dan mengirim `mailroute-kontak-template.xlsx` ber-style (lihat 5.1.3). Bukan halaman, hanya unduhan. |
| `/dashboard/templates` | `Livewire\Templates\Index` | Daftar template + preview ringkas, duplikat, hapus. |
| `/dashboard/templates/{template}/edit` | `Livewire\Templates\Edit` | Form subjek + HTML/teks, sidebar variabel, preview dengan data contoh. |
| `/dashboard/broadcasts` | `Livewire\Broadcasts\Index` | Daftar kampanye + status + progress bar. |
| `/dashboard/broadcasts/create` | `Livewire\Broadcasts\Wizard` | 4 langkah: Audiens → Konten (dengan picker variabel: Subjek/HTML/Teks) → Pengiriman → Review. |
| `/dashboard/broadcasts/{broadcast}` | `Livewire\Broadcasts\Show` | Progress, counter, aksi pause/resume/cancel, tabel penerima (paginate 50) + error per penerima, tombol ke email di send log. |

Tambahkan juga ke daftar redirect "landing page per role" di `routes/web.php` supaya role yang hanya
punya akses broadcast tidak jatuh ke halaman kosong.

### 7.2 Pola UI yang dipakai

- Semua halaman memakai `x-ui.page-header`, `x-ui.card :padding="false"`, `x-ui.empty`, `x-ui.modal`,
  `x-ui.button`, dan `dispatch('toast')` — sama seperti Providers/Users.
- Daftar: tabel di desktop, kartu bertumpuk di mobile (pola `livewire/emails/index.blade.php`).
- Progress kampanye: bar `h-1` + angka tabular, seperti bar kuota provider.
- Preview: iframe `sandbox="allow-popups"` dengan tinggi tetap — sama seperti `email-body`.
- **Diperbarui 2026-12-27:** isi template dan broadcast kini ditulis di editor Tiptap (`<x-ui.editor>`), dengan mode sumber HTML.
  Catatan awal di bawah ini tidak berlaku lagi.
- Editor template sengaja **textarea monospace + panel preview**, bukan rich text editor. Konsisten
  dengan halaman Compose yang sudah ada dan tidak menambah dependensi JS. Rich editor (Tiptap dll.)
  dicatat sebagai pekerjaan lanjutan.

### 7.3 Perluasan kecil pada komponen yang ada

- `resources/views/components/ui/status.blade.php`: tambahkan tone untuk `running`, `paused`,
  `completed`, `draft`, `pending`, `skipped` (sekarang semua jatuh ke `neutral`).
- `resources/views/components/email-body.blade.php`: terima `html`/`text` mentah (bukan hanya model
  `Email`) supaya bisa dipakai preview template dan wizard. Perubahan ini kecil dan tetap
  kompatibel dengan pemanggil lama.
- `resources/views/components/ui/icon.blade.php`: tambah `upload`, `pause`, `play`, `trash`, `tag`,
  `filter` (sekarang belum ada, dan halaman baru membutuhkannya).

## 8. Permission dan keamanan

### 8.1 Permission baru

Di `app/Auth/Permission.php`:

| Key | Label | Grup |
| --- | --- | --- |
| `view_contacts` | View contacts | Audience |
| `manage_contacts` | Import & edit contacts | Audience |
| `view_templates` | View templates | Audience |
| `manage_templates` | Manage templates | Audience |
| `view_broadcasts` | View broadcasts | Audience |
| `manage_broadcasts` | Create, pause, cancel broadcasts | Audience |

Sampai fase 2 sudah ada empat permission (`view_contacts`, `manage_contacts`, `view_templates`,
`manage_templates`); dua sisanya (`view_broadcasts`, `manage_broadcasts`) menyusul di fase 3 supaya halaman
Roles tidak menampilkan izin untuk fitur yang belum ada.

Konsekuensi yang harus ditangani: role non-owner yang sudah ada **tidak otomatis** mendapat permission
baru. Tambahkan migration data kecil:

```php
$grants = [
    'Admin'     => ['view_contacts', 'manage_contacts', 'view_templates', 'manage_templates', 'view_broadcasts', 'manage_broadcasts'],
    'Developer' => ['view_contacts', 'view_templates', 'view_broadcasts'],
];
// Owner sudah otomatis (is_owner = true).
```

Owner tidak perlu disentuh: `Role::allows()` mengembalikan `true` untuk `is_owner`.

Setiap komponen Livewire baru memakai `boot()` + `$this->authorize(...)` (pola `Livewire\Settings`),
bukan hanya `mount()`, supaya aksi Livewire juga ikut dijaga.

### 8.2 Keamanan

| Ancaman | Mitigasi |
| --- | --- |
| Template disusupi `@php` / `{{ }}` Blade | Renderer sendiri, bukan Blade (lihat 5.3). |
| Data kontak berisi HTML/JS | Escape `htmlspecialchars` untuk body HTML; preview di iframe `sandbox`. |
| Header injection lewat subjek | Buang `\r` dan `\n` dari hasil render subjek. |
| Import CSV besar/berbahaya | Batas 10 MB, cek ekstensi + isi, baca streaming per chunk, tidak pernah `eval`/`unserialize`. |
| XLSX sebagai zip tidak tepercaya (zip bomb, path traversal di nama entri) | Batas ukuran file + batas 50.000 baris + batas 30 kolom; OpenSpout membaca via `ZipArchive`/XMLReader, bukan ekstraksi ke disk, jadi tidak ada penulisan ke path dari isi arsip. |
| XXE lewat `sharedStrings.xml` / `sheet1.xml` | libxml di PHP 8 (≥ 2.9) menonaktifkan external entity secara default; OpenSpout memakai XMLReader tanpa opsi yang mengaktifkannya. Tidak ada `LIBXML_NOENT` di jalur kita. |
| Formula jahat di XLSX (`WEBSERVICE`, `HYPERLINK`, DDE) | Formula tidak dievaluasi — hanya nilai cache yang dibaca. Tidak ada `PhpSpreadsheet::calculate()`. |
| Nilai sel berisi `=cmd|...` diimpor lalu diekspor lagi | Ekspor memakai `safeCell()`; nilai yang berawalan `=`, `+`, `-`, `@` diawali kutip. |
| Template unduhan jadi vektor XSS | Isinya ditulis server dengan nilai statis; tidak ada input user yang masuk ke file. Header respons `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet` + `X-Content-Type-Options: nosniff`. |
| File impor tertinggal di disk | `ImportContactsJob` menghapus file di blok `finally`, dan `contact_imports` lama dibersihkan oleh `emails:prune` (file yatim > 24 jam ikut dihapus). |
| Formula injection saat ekspor kontak | Pakai `EmailDownloadController::safeCell()` yang sudah ada. |
| Token unsubscribe bisa ditebak | 40 karakter acak kriptografis, unique index, GET hanya konfirmasi. |
| Enumerasi kampanye lewat URL | `broadcasts.id` UUID. |
| Kontak dihapus padahal masih dipakai kampanye | `broadcast_recipients` menyimpan snapshot `address`/`name`/`data`; `contact_id` null on delete. |
| PII tersimpan plaintext | Dicatat sebagai risiko yang diterima; opsi enkripsi kolom `custom` tersedia bila diminta. |

## 9. API (opsional, fase lanjutan)

Tidak masuk v1. Rancangan supaya tidak perlu membongkar apa pun nanti:

- `POST /broadcasts` (buat draft), `POST /broadcasts/{id}/start`, `GET /broadcasts/{id}` (status + counter),
  `POST /contacts` (upsert satu kontak), `GET /contacts`.
- Autentikasi memakai middleware `api.key` yang sudah ada, dengan permission `sending_access` untuk
  `POST /contacts` dan `full_access` untuk broadcast.
- Bentuk respons mengikuti gaya Resend (`{id}`, `{object: 'broadcast', status, counters}`), agar konsisten
  dengan `EmailController::present()`.

## 10. Rencana implementasi (dari risiko terendah)

| Fase | Isi | Sentuh jalur kirim? | Risiko | Estimasi |
| --- | --- | --- | --- | --- |
| **0. Fondasi** ✅ selesai | Ekstrak `App\Support\Address` dari `EmailIntake::validAddress()`; tambah icon & tone status; generalisasi props `email-body`; migration kolom `emails.broadcast_id` (nullable, tanpa FK; constraint menyusul di fase 3). | Tidak (refactor + kolom kosong) | Rendah | 0,5 hari |
| **1. Kontak** ✅ selesai | `openspout/openspout:^4.33`; migration contacts/lists/imports, model, `Contacts\Index`, `Contacts\Import`, `CsvContactReader`/`XlsxContactReader`, `ImportContactsJob`, **generator template XLSX ber-style + route unduh**, ekspor CSV, permission, tes. | Tidak | Rendah | 3–4 hari |
| **2. Template** ✅ selesai | Model + cache variabel, renderer (escape HTML, subjek bebas CRLF, `custom.key`), `Templates\Index`, `Templates\Edit` dengan click-to-insert, preview iframe, deteksi variabel tak dikenal, permission + tes. | Tidak | Rendah | 2 hari |
| **3. Broadcast inti** ✅ selesai | Model + snapshot audiens (`BroadcastLauncher`), `DispatchBroadcastJob` (klaim `FOR UPDATE SKIP LOCKED`, render, footer, header `List-Unsubscribe`), `broadcasts:tick`, `Broadcasts\Index`, `Wizard` 4 langkah, `Show` (progress, pause/resume/cancel, tabel penerima). | Ya, tapi hanya *memanggil* `EmailIntake` | Sedang | 3–4 hari |
| **4. Kepatuhan & operasi** ✅ selesai | Rute `/u/{token}` (GET konfirmasi, POST aksi, CSRF dikecualikan untuk one-click), header `List-Unsubscribe`, footer otomatis, setelan Broadcast di halaman Settings, `broadcasts:tick` di scheduler. Prune kontak belum. | Tidak (hanya header) | Sedang | 1–2 hari |
| **5. Pemolesan** ✅ selesai | Aksi massal kontak (pilih per baris/halaman, tambah ke list, unsubscribe, hapus), `emails:prune` diperluas (kampanye selesai, laporan impor, file impor yatim, kontak unsubscribe sesuai `contact_retention_days`), DemoSeeder audiens + 2 kampanye, README & dokumen ini, tes tambahan. | Tidak | Rendah | 1–2 hari |

Total kasar 11–14 hari kerja. Setiap fase berhenti di titik yang bisa dirilis: setelah fase 1 kontak
sudah berguna sendiri (impor XLSX + template + ekspor), setelah fase 2 template bisa dipakai untuk
compose manual ("pakai template" di halaman Compose sebagai bonus murah), setelah fase 3 broadcast jalan.

Urutan ini dipilih supaya tiga fase pertama tidak menyentuh `SendEmailJob`, `EmailRouter`, dan
`QuotaManager` — bagian yang paling berisiko kalau diubah.

## 11. Rencana tes

Unit:

- `TemplateRenderer`: variabel dikenal, variabel tidak dikenal → kosong, escape HTML, escape subjek
  (`\r\n` dibuang), `{{ custom.company }}`, footer otomatis hanya saat `unsubscribe_url` tidak dipakai.
- Parser CSV: delimiter `,` / `;` / tab, BOM, header duplikat, baris kosong.
- Parser XLSX (`XlsxContactReader`): baca sheet pertama, pilih sheet lain, header + baris, sel kosong,
  angka bulat besar tidak jadi notasi ilmiah, sel tanggal jadi `Y-m-d`, sel formula kosong dilaporkan.
  Fixture dibuat saat test dengan `OpenSpout\Writer\XLSX\Writer` (tidak menyimpan binary di repo).
- `ContactTemplateWriter`: file hasil generate bisa dibuka kembali oleh `XlsxContactReader` dengan header
  `email,name,company,phone`, ada 3 baris contoh, sheet "Petunjuk" ada, freeze pane + autofilter terpasang
  (cek lewat `SheetView`/XML hasil tulis).
- Normalisasi & dedupe email (kapitalisasi, spasi, NBSP).

Feature (`RefreshDatabase`, `FakeDriverFactory`):

- Permission: Viewer tidak bisa membuka kontak/template/broadcast; Developer hanya baca; Editor (role
  baru di test) bisa kelola. `GET /dashboard/contacts/import/template` tanpa `manage_contacts` → 403.
- Unduh template: 200, `Content-Type` xlsx, `Content-Disposition` berisi `mailroute-kontak-template.xlsx`,
  dan file yang dikirim bisa diparse ulang.
- Impor XLSX: file 5 baris (2 duplikat, 1 invalid, 1 baris `@contoh.test`) → counter
  `created/updated/skipped/failed` benar, baris contoh dilewati, kontak masuk list, error tercatat.
- Impor CSV 5 baris dengan skenario yang sama (memastikan dua reader berperilaku identik).
- Impor `.xls` → ditolak dengan pesan "Simpan ulang sebagai .xlsx".
- Template: simpan dengan variabel tidak dikenal → warning; preview merender data contoh.
- Broadcast: 3 kontak (1 unsubscribed) → dispatcher membuat 2 email, yang unsubscribed `skipped`,
  isi terpersonalisasi (`"Halo Raka"`), `broadcast_id` terisi, tag `broadcast:<id>` ada.
- Dispatcher idempoten: jalankan dua kali paralel (simulasi dua tick) → tidak ada email ganda.
- Window: `window = 1` → tick pertama hanya meng-enqueue 1 email.
- `per_minute = 10` → tick kedua dalam menit yang sama tidak menambah.
- Pause: setelah pause tidak ada penerima baru `queued`; resume melanjutkan.
- Cancel: penerima `pending` → `canceled`, email `queued` → `canceled`.
- Rekonsiliasi: email ditandai `sent` langsung di DB → tick berikutnya penerima jadi `sent`, counter naik.
- Unsubscribe: `GET` tidak mengubah status, `POST` mengubah; token salah → 404; kontak yang
  unsubscribe di tengah kampanye dilewati saat refill.
- Ekspor CSV kontak: nilai berawalan `=` di-escape.

Perintah:

```bash
php artisan test
```

Butuh PostgreSQL dengan schema `testing` (`CREATE SCHEMA testing;`) sesuai `phpunit.xml`.

## 12. Risiko dan mitigasi

| Risiko | Dampak | Mitigasi |
| --- | --- | --- |
| Volume `emails.html` membengkak (10.000 × HTML newsletter) | Storage besar | TOAST Postgres mengompresi HTML repetitif; `emails:prune` yang ada sudah membersihkan; `contact_retention_days`/retensi global bisa diperpendek. |
| Kiriman tidak sampai (bounce) tidak terdeteksi — belum ada webhook provider | Kualitas list menurun | v1: status manual `bounced` + `failed` dari percobaan kirim. Fase lanjutan: webhook Resend/SendGrid → `contacts.status`. |
| Provider lambat / limit kecil → email menunggu | Kampanye lama | Dispatcher window + `per_minute`; `SendEmailJob::MAX_CAPACITY_WAIT_HOURS = 24` membatasi tunggu; UI menampilkan jumlah `queued`. |
| Worker mati saat dispatcher berjalan | Penerima macet `queued` | Tick + rekonsiliasi setiap menit; tidak ada state yang hanya hidup di memori. |
| Template diedit setelah kampanye jalan | Isi berubah / tidak konsisten | Snapshot `html/text/subject` disimpan di `broadcasts` saat launch, dan isi dirender per email saat enqueue. |
| Dua dispatcher mengirim penerima sama | Email ganda | `FOR UPDATE SKIP LOCKED` + transisi `pending → queued` di dalam transaksi. |
| Deliverability buruk (domain baru, volume besar) | Masuk spam | Anjuran di UI: mulai dari list kecil, atur `per_minute`, pastikan SPF/DKIM domain provider sudah benar; unsubscribe + footer wajib aktif. |
| Nomor telepon/NIK jadi `8.123E+11` di XLSX | Data kontak rusak | Format angka bulat lewat `sprintf('%.0f')`, sheet Petunjuk menyuruh set kolom ke Text; nilai yang terlanjur rusak terlihat di ringkasan preview. |
| File XLSX dari sistem lain tanpa cached value (formula) | Kolom kosong tanpa penjelasan | Baris dilaporkan "sel formula tanpa nilai", bukan dilewati diam-diam. |
| `upload_max_filesize` server masih 2M | Upload 10 MB gagal sebelum validasi | Peringatan di halaman impor dari `ini_get()` + nilai yang disarankan; dokumentasi deploy diperbarui. |
| Nama kontak berisi HTML | XSS di preview | Escape + iframe sandbox + `srcdoc` (pola `email-body`). |

## 13. Pemeliharaan data

`emails:prune` (harian 03:00 lewat scheduler) sekarang menangani:

| Data | Aturan |
| --- | --- |
| Emails + attempt + lampiran | Lebih tua dari `retention_days`, kecuali status `queued`/`sending`/`scheduled`. |
| Kampanye | Status `completed`/`canceled` dengan `finished_at` lebih tua dari `retention_days` (penerima ikut terhapus lewat cascade). |
| Laporan impor + file | Lebih tua dari `retention_days`; file impor yatim tanpa baris laporan dihapus setelah 24 jam. |
| Kontak | Hanya yang `unsubscribed` **dan** lebih tua dari `contact_retention_days`, kalau setelan itu diisi. |

Kontak berlangganan tidak pernah dihapus oleh prune, dan email yang masih di antrean tidak pernah dihapus.

## 14. Yang sengaja tidak masuk v1

- Tracking open/click (pixel dan link wrapping) — mailroute adalah router, bukan marketing platform;
  menambahkannya berarti mengubah isi email user dan menyimpan event tambahan.
- A/B test, automation/drip sequence, segment builder berbasis query bebas.
- Webhook bounce/complaint dari provider.
- Multi-kanal (SMS/WhatsApp) — hanya bentuk skemanya yang disiapkan.

## 15. Daftar file

Baru:

```
app/Broadcasts/TemplateRenderer.php
app/Broadcasts/RenderedEmail.php
app/Contacts/ContactFileReader.php            (interface)
app/Contacts/CsvContactReader.php
app/Contacts/XlsxContactReader.php
app/Contacts/ContactTemplateWriter.php        (generator XLSX ber-style, 5.1.3)
app/Support/Address.php
app/Models/Contact.php, ContactList.php, Template.php, Broadcast.php,
           BroadcastRecipient.php, ContactImport.php
app/Jobs/DispatchBroadcastJob.php
app/Jobs/ImportContactsJob.php
app/Livewire/Contacts/Index.php, Import.php
app/Livewire/Templates/Index.php, Edit.php
app/Livewire/Broadcasts/Index.php, Wizard.php, Show.php
app/Http/Controllers/UnsubscribeController.php
app/Http/Controllers/ContactDownloadController.php
database/migrations/2026_12_01_000001_create_broadcast_tables.php
database/migrations/2026_12_01_000002_add_broadcast_id_to_emails.php
database/migrations/2026_12_01_000003_grant_audience_permissions.php
resources/views/livewire/contacts/index.blade.php, import.blade.php
resources/views/livewire/templates/index.blade.php, edit.blade.php
resources/views/livewire/broadcasts/index.blade.php, wizard.blade.php, show.blade.php
resources/views/unsubscribe/show.blade.php, done.blade.php
tests/Unit/TemplateRendererTest.php, AddressTest.php, ContactSpreadsheetTest.php
tests/Feature/ContactsTest.php, ContactImportTest.php, TemplatesTest.php, BroadcastTest.php
```

Diubah:

```
composer.json                                 (+ openspout/openspout:^4.33)
app/Auth/Permission.php                       (+6 permission)
app/Models/Setting.php                        (+4 default)
app/Services/EmailIntake.php                  (pakai App\Support\Address)
app/Models/Email.php                          (+ broadcast_id di $fillable, relasi broadcast())
routes/web.php                                (+4 halaman, +2 rute publik, +rute unduh template, landing page)
routes/console.php                            (+broadcasts:tick, +Schedule)
bootstrap/app.php                             (+CSRF except untuk /u/*)
resources/views/layouts/app.blade.php         (+grup Audience)
resources/views/livewire/settings.blade.php   (+tab Broadcast)
resources/views/components/ui/status.blade.php (+tone baru)
resources/views/components/ui/icon.blade.php  (+5 ikon)
resources/views/components/email-body.blade.php (props html/text)
database/seeders/DemoSeeder.php               (+data contoh)
README.md                                     (+bagian broadcast; catatan upload 12M, ekstensi PHP)
```

## 16. Pertanyaan yang perlu diputuskan sebelum fase 3

1. Apakah satu kontak boleh berada di banyak list? (Rancangan ini: ya, pivot many-to-many.)
2. Apakah broadcast boleh memakai template yang sedang diedit orang lain? (Rancangan ini: ya, snapshot
   saat launch melindungi hasil.)
3. Apakah `from` per broadcast boleh menimpa default sender provider? (Rancangan ini: ya, tapi
   `OutgoingMessage::forProvider()` tetap bisa menggantinya dengan From provider — perlu diputuskan
   mana yang menang untuk broadcast.)
4. Retensi: ikut `retention_days` global atau setelan khusus broadcast?

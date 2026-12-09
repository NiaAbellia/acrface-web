# FaceAuth - ArcFace Face Recognition

Sistem autentikasi dan verifikasi wajah berbasis web menggunakan metode ArcFace dengan model InsightFace buffalo_l.

## Fitur
- Registrasi akun menggunakan email dan password.
- Registrasi wajah menggunakan 3 foto.
- Deteksi wajah yang sudah terdaftar.
- Login menggunakan email dan password.
- Verifikasi wajah melalui kamera.
- Perhitungan Cosine Similarity.
- Threshold kemiripan sebesar 0.80.
- Pengukuran waktu respons server dan client.
- Penyimpanan riwayat verifikasi pada database MySQL.

## Teknologi

| Teknologi | Fungsi |
|---|---|
| HTML | Struktur website |
| CSS | Desain antarmuka |
| JavaScript | Kamera dan komunikasi API |
| PHP | Backend website |
| MySQL | Penyimpanan data |
| Python | Pemrosesan wajah |
| Flask | REST API |
| InsightFace | Face Recognition |
| ArcFace buffalo_l | Model pengenalan wajah |
| OpenCV | Pemrosesan gambar |
| Google Colab | Server model |
| Ngrok | Penghubung server dengan website |
| InfinityFree | Web Hosting |

## Arsitektur Sistem

```mermaid
flowchart TD
    A[Pengguna dan Kamera] <--> B[Website InfinityFree]
    B <--> C[PHP Backend]
    C <--> D[Database MySQL]
    C <--> E[Ngrok]
    E <--> F[Google Colab - Flask API]
    F <--> G[InsightFace buffalo_l]
```

## Struktur Project

```text
acrface-web/
├── website/
│   ├── api.php
│   ├── config.example.php
│   ├── index.html
│   ├── face-id.jpg
│   ├── terbuka.png
│   └── terkunci.png
├── colab/
│   └── Notebook Google Colab
├── database/
│   └── database.sql
├── .gitignore
└── README.md
```

## Cara Menjalankan Project

1. Clone atau download repository.
2. Import database.sql melalui phpMyAdmin.
3. Salin config.example.php menjadi config.php.
4. Isi konfigurasi database.
5. Buka notebook pada Google Colab.
6. Instal library yang diperlukan.
7. Masukkan token Ngrok dan SECRET.
8. Jalankan notebook Google Colab.
9. Salin URL Ngrok ke ML_URL pada config.php.
10. Samakan SECRET Colab dengan ML_SECRET.
11. Upload file website ke hosting PHP.
12. Buka website dan lakukan registrasi wajah.

## Metode Verifikasi

Sistem menggunakan embedding wajah berdimensi 512 dan Cosine Similarity untuk menghitung kemiripan wajah.

- Similarity >= 0.80: DITERIMA.
- Similarity < 0.80: DITOLAK.

## Keamanan Data

- Password disimpan menggunakan password hashing.
- Komunikasi API menggunakan X-Secret.
- Kredensial asli tidak disertakan dalam repository.
- Database hanya berisi struktur tabel.
- Data biometrik pengguna tidak disertakan.

## Keterbatasan

- Google Colab harus aktif agar verifikasi wajah berjalan.
- URL Ngrok harus sesuai dengan konfigurasi website.
- Belum terdapat fitur liveness detection.
- Model pretrained InsightFace mengikuti ketentuan lisensinya.

## Tujuan Project

Project ini dikembangkan untuk pembelajaran dan penelitian mengenai implementasi pengenalan serta verifikasi wajah menggunakan metode ArcFace berbasis web.

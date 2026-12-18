<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Konfirmasi Penghapusan Akun EV</title>
</head>
<body>
    <main>
        <h1>Konfirmasi permintaan penghapusan akun</h1>
        <p>Halo {{ $name }},</p>
        <p>Kami menerima permintaan untuk menonaktifkan akun EV Anda. Untuk melanjutkan, konfirmasikan melalui tombol berikut.</p>
        <p><a href="{{ $confirmationUrl }}">Konfirmasi penghapusan akun</a></p>
        <p>Tautan ini berlaku selama {{ $expiresInMinutes }} menit dan hanya dapat digunakan satu kali.</p>
        <p>Proses ini menggunakan soft delete: akun tidak dihapus secara fisik dan sebagian riwayat terkait dapat tetap tersimpan. Jika Anda tidak meminta proses ini, abaikan email ini.</p>
    </main>
</body>
</html>

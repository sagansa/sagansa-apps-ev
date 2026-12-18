<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Konfirmasi Penghapusan Akun</title>
</head>
<body>
    <main>
        <h1>Konfirmasi penghapusan akun</h1>
        <p>Jika Anda melanjutkan, akun akan dinonaktifkan melalui soft delete, bukan dihapus secara fisik. Sebagian riwayat terkait akun dapat tetap tersimpan.</p>
        <p>Penghapusan akun tidak otomatis membatalkan langganan Apple App Store atau Google Play. Jika Anda memiliki langganan aktif, batalkan melalui store terkait agar tidak tertagih lagi.</p>
        <form method="POST" action="{{ request()->fullUrl() }}">
            @csrf
            <button type="submit">Ya, nonaktifkan akun saya</button>
        </form>
    </main>
</body>
</html>

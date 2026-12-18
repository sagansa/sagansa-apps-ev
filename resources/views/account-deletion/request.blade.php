<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Permintaan Penghapusan Akun</title>
</head>
<body>
    <main>
        <h1>Permintaan penghapusan akun</h1>
        @if ($requestSent)
            <p role="status">Jika alamat email tersebut terdaftar, kami akan mengirim tautan konfirmasi. Silakan periksa kotak masuk Anda.</p>
        @else
            <p>Masukkan alamat email yang terdaftar di EV, termasuk email yang digunakan untuk mendaftar dengan Google.</p>
        @endif

        <form method="POST" action="{{ route('account-deletion.request') }}">
            @csrf
            <label for="email">Alamat email</label>
            <input id="email" name="email" type="email" autocomplete="email" required>
            @error('email')
                <p role="alert">{{ $message }}</p>
            @enderror
            <button type="submit">Kirim tautan konfirmasi</button>
        </form>

        <section aria-labelledby="deletion-details">
            <h2 id="deletion-details">Yang perlu diketahui</h2>
            <p>Permintaan ini menonaktifkan akun melalui soft delete; akun tidak dihapus secara fisik. Sebagian riwayat terkait akun Anda dapat tetap tersimpan.</p>
            <p>Penghapusan akun tidak membatalkan tagihan toko aplikasi. Batalkan langganan secara terpisah melalui toko tempat Anda berlangganan.</p>
        </section>
    </main>
</body>
</html>

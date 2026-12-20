<x-guest-layout>
    <div class="pt-4 bg-gray-100">
        <div class="min-h-screen flex flex-col items-center pt-6 sm:pt-0">
            <div>
                <x-authentication-card-logo />
            </div>

            <div class="w-full sm:max-w-2xl mt-6 p-6 bg-white shadow-md overflow-hidden sm:rounded-lg prose">
                <h2>Kebijakan Privasi</h2>
                <p>Terakhir diperbarui: 22 Agustus 2026</p>
                <p class="text-sm">
                    <a href="{{ route('privacy.en') }}" class="underline">English version</a>
                </p>

                <p>
                    Kebijakan ini menjelaskan bagaimana EV Charge ID (&ldquo;kami&rdquo;) mengumpulkan,
                    menggunakan, menyimpan, dan membagikan data ketika Anda menggunakan aplikasi dan
                    situs kami (&ldquo;Layanan&rdquo;). Dengan menggunakan Layanan, Anda menyetujui
                    praktik yang dijelaskan di halaman ini.
                </p>

                <h3>1. Data yang Kami Kumpulkan</h3>
                <ul>
                    <li>
                        <strong>Data akun:</strong> nama, alamat email, dan (opsional) foto profil
                        saat Anda mendaftar melalui email + OTP, Sign in with Apple, atau Google
                        Sign-In. Kami tidak menyimpan kata sandi layanan pihak ketiga Anda.
                    </li>
                    <li>
                        <strong>Data lokasi:</strong> bila Anda mengizinkan, kami mengakses lokasi
                        perangkat saat aplikasi digunakan (when-in-use) untuk menampilkan SPKLU
                        terdekat di peta dan menghitung jarak. Kami tidak menyimpan riwayat lokasi
                        berkelanjutan di server.
                    </li>
                    <li>
                        <strong>Data penggunaan:</strong> catatan sesi charging yang Anda buat,
                        data kendaraan dan kesehatan baterai (SoH) yang Anda masukkan, favorit, dan
                        pin pribadi di peta.
                    </li>
                    <li>
                        <strong>Konten yang Anda kirim:</strong> review dan foto yang Anda unggah
                        untuk stasiun pengisian.
                    </li>
                    <li>
                        <strong>Data transaksi:</strong> status langganan &ldquo;Bebas Iklan&rdquo;
                        Anda (aktif/tidak, level paket) untuk menampilkan atau menyembunyikan iklan.
                        Detail pembayaran diproses sepenuhnya oleh Apple dan tidak pernah kami
                        simpan.
                    </li>
                    <li>
                        <strong>Data teknis:</strong> log server standar (alamat IP, jenis
                        perangkat, waktu permintaan) untuk keamanan dan keandalan Layanan.
                    </li>
                </ul>

                <h3>2. Iklan &amp; Data Pihak Ketiga (Google AdMob)</h3>
                <p>
                    Versi gratis Layanan menayangkan iklan melalui Google AdMob. Untuk menayangkan
                    iklan, Google dapat mengumpulkan identifier perangkat dan data interaksi iklan.
                    Iklan dapat dipersonalisasi hanya apabila:
                </p>
                <ul>
                    <li>Anda mengizinkan pelacakan melalui prompt App Tracking Transparency (iOS), dan/atau</li>
                    <li>Anda memberikan persetujuan yang sesuai pada formulir persetujuan iklan (UMP) yang tampil di aplikasi.</li>
                </ul>
                <p>
                    Jika Anda menolak, iklan yang ditampilkan bersifat non-personalized. Anda dapat
                    mengubah pilihan ini kapan saja melalui pengaturan pelacakan di perangkat,
                  pengaturan iklan Google, atau dengan mereset identifier iklan perangkat Anda.
                    Informasi lengkap mengenai cara Google menggunakan data tersedia di
                    <a href="https://policies.google.com/technologies/partner-sites" target="_blank" rel="noopener">kebijakan privasi Google</a>.
                    Seluruh iklan dapat dihilangkan dengan berlangganan paket &ldquo;Bebas Iklan&rdquo;.
                </p>

                <h3>3. Cara Kami Menggunakan Data</h3>
                <ul>
                    <li>Menyediakan fitur inti: peta SPKLU, detail stasiun, ketersediaan, navigasi.</li>
                    <li>Menyimpan dan menyinkronkan catatan charging, kendaraan, dan favorit Anda antar perangkat.</li>
                    <li>Menampilkan review dan foto komunitas serta memoderasi konten.</li>
                    <li>Mengelola status langganan dan entitlement &ldquo;Bebas Iklan&rdquo; Anda.</li>
                    <li>Menjaga keamanan, mencegah penyalahgunaan, dan memperbaiki keandalan Layanan.</li>
                </ul>
                <p>Kami <strong>tidak menjual</strong> data pribadi Anda.</p>

                <h3>4. Dengan Siapa Data Dibagikan</h3>
                <ul>
                    <li><strong>Penyedia hosting</strong> yang menjalankan server Layanan kami.</li>
                    <li><strong>Google (AdMob)</strong> untuk periklanan, sebagaimana dijelaskan di bagian 2.</li>
                    <li><strong>Apple</strong> untuk pemrosesan pembayaran dan validasi langganan.</li>
                    <li>Sumber data publik pemerintah/PLN <em>menerima</em> data dari kami sebagai klien API; kami tidak mengirim data pribadi Anda ke layanan tersebut.</li>
                </ul>
                <p>
                    Kami dapat mengungkap data bila diwajibkan oleh hukum, proses hukum, atau
                    permintaan resmi otoritas yang berwenang.
                </p>

                <h3>5. Penyimpanan &amp; Keamanan</h3>
                <p>
                    Penghapusan akun saat ini menggunakan <em>soft-delete</em>: baris akun tetap
                    tersimpan dengan penanda <code>deleted_at</code> dan akses akun dicabut. Beberapa
                    kolom identitas akun diubah atau dikosongkan, token akses dicabut, dan entitlement
                    langganan lokal dihapus. Proses ini tidak menghapus secara fisik seluruh data akun.
                </p>
                <p>
                    Data relasional seperti riwayat charging, kendaraan, data baterai, dan catatan lain
                    yang terkait dengan akun dapat tetap tersimpan untuk menjaga integritas catatan
                    layanan. Penghapusan akun juga tidak membatalkan langganan yang dikelola melalui
                    Apple App Store atau Google Play; langganan tersebut harus dibatalkan terpisah di
                    store terkait. Untuk memulai permintaan, buka
                    <a href="https://ev.sagansa.id/account-deletion">halaman penghapusan akun</a>.
                </p>
                <p>
                    Kami menerapkan langkah teknis dan organisasi yang wajar untuk melindungi data —
                    termasuk enkripsi transport HTTPS — namun tidak ada sistem yang sepenuhnya bebas risiko.
                </p>

                <h3>6. Hak Anda</h3>
                <ul>
                    <li><strong>Akses &amp; koreksi:</strong> perbarui data profil dan kendaraan langsung di dalam aplikasi (tab Akun).</li>
                    <li><strong>Penghapusan akun:</strong> ajukan melalui tab Akun &rarr; Hapus Akun di aplikasi atau <a href="https://ev.sagansa.id/account-deletion">halaman penghapusan akun</a>. Akun diberi soft-delete; data relasional tertentu dapat tetap tersimpan, sebagaimana dijelaskan di bagian retensi.</li>
                    <li><strong>Menarik persetujuan iklan:</strong> melalui pengaturan pelacakan/consent sebagaimana dijelaskan di bagian 2, atau dengan berlangganan &ldquo;Bebas Iklan&rdquo;.</li>
                    <li><strong>Keluhan:</strong> sampaikan melalui halaman <a href="{{ route('contact') }}">kontak</a> kami.</li>
                </ul>

                <h3>7. Anak-anak</h3>
                <p>
                    Layanan tidak ditujukan bagi anak di bawah 13 tahun, dan kami tidak dengan
                    sengaja mengumpulkan data dari anak-anak. Bila Anda meyakini seorang anak telah
                    memberikan data kepada kami, hubungi kami agar data tersebut dihapus.
                </p>

                <h3>8. Perubahan Kebijakan</h3>
                <p>
                    Kami dapat memperbarui Kebijakan Privasi ini dari waktu ke waktu. Versi terbaru
                    selalu tersedia di halaman ini dengan tanggal pembaruan di bagian atas.
                </p>

                <h3>9. Kontak</h3>
                <p>
                    Pertanyaan mengenai kebijakan ini dapat disampaikan melalui halaman
                    <a href="{{ route('contact') }}">kontak</a> di situs kami.
                </p>
            </div>
        </div>
    </div>
</x-guest-layout>

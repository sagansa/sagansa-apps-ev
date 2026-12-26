<?php

// Copy banner persetujuan cookie versi Bahasa Indonesia. Dipakai partial
// resources/views/partials/cookie-consent.blade.php. Google Analytics/GTM
// baru dimuat setelah pengunjung menekan "Terima" — pilihan disimpan di
// localStorage (kunci cookie_consent) dan cookie fungsional seperti
// preferensi bahasa tetap berjalan tanpa terpengaruh.

return [
    'region_label' => 'Persetujuan cookie',
    'title' => 'Cookie & privasi',
    'body' => 'Kami memakai cookie fungsional untuk mengingat preferensi Anda, dan cookie analitik (Google Analytics) untuk memahami penggunaan situs. Cookie analitik hanya aktif setelah Anda menyetujuinya.',
    'accept' => 'Terima',
    'deny' => 'Tolak',
];

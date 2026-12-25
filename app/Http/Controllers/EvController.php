<?php

namespace App\Http\Controllers;

use App\Models\Charger;
use App\Models\ChargerLocation;
use App\Models\ChargingType;
use App\Models\Product;
use App\Models\Provider;
use App\Models\CurrentCharger;
use App\Models\PowerCharger;
use App\Models\TypeCharger;
use App\Models\Province;
use App\Models\City;
use App\Models\LocationCategory;
use App\Models\PlnChargerLocation;
use App\Models\PlnChargerLocationDetail;
use App\Services\GeocodingService;
use Illuminate\Http\Request;

class EvController extends Controller
{
    public function index(): \Illuminate\Contracts\View\View
    {
        $productTourFeatures = [
            [
                'id' => 'spklu-map',
                'label' => 'Peta SPKLU',
                'title' => 'Temukan titik SPKLU di sekitar Anda.',
                'description' => 'Jelajahi peta SPKLU dengan pencarian dan filter, lengkap dengan penanda jumlah titik di tiap area.',
                'asset' => 'spklu-map',
                'alt' => 'Peta SPKLU EV Charge ID',
            ],
            [
                'id' => 'trip-planner',
                'label' => 'Trip Planner',
                'title' => 'Rencanakan perjalanan sebelum berangkat.',
                'description' => 'Siapkan charging stop dan kebutuhan energi untuk perjalanan listrik Anda.',
                'asset' => 'trip-planner',
                'alt' => 'Trip Planner EV Charge ID',
            ],
            [
                'id' => 'charging-session',
                'label' => 'Charging Session',
                'title' => 'Simpan setiap sesi charging.',
                'description' => 'Catat energi, durasi, dan biaya agar pengalaman charging mudah dipahami kembali.',
                'asset' => 'charging-session',
                'alt' => 'Charging Session EV Charge ID',
            ],
            [
                'id' => 'charging-analytics',
                'label' => 'Charging Analytics',
                'title' => 'Ubah riwayat menjadi insight.',
                'description' => 'Lihat pola biaya dan efisiensi dari sesi charging yang sudah tersimpan.',
                'asset' => 'charging-analytics',
                'alt' => 'Charging analytics EV Charge ID',
            ],
            [
                'id' => 'my-ev',
                'label' => 'My EV + SOH',
                'title' => 'Kenali kendaraan dari cockpit-nya.',
                'description' => 'Pantau kendaraan, baterai, dan State of Health dalam satu tampilan.',
                'asset' => 'my-ev-cockpit',
                'alt' => 'My EV cockpit and State of Health EV Charge ID',
            ],
            [
                'id' => 'providers',
                'label' => 'Provider',
                'title' => 'Bandingkan provider dan tarifnya.',
                'description' => 'Lihat daftar provider SPKLU beserta tarif, biaya admin, dan jumlah lokasinya dalam satu tempat.',
                'asset' => 'providers',
                'alt' => 'Daftar provider SPKLU EV Charge ID',
            ],
            [
                'id' => 'ev-market',
                'label' => 'EV Market',
                'title' => 'Baca pasar EV Indonesia.',
                'description' => 'Tab EV Market merangkum pangsa pasar, tren penjualan, dan katalog kendaraan listrik di Indonesia.',
                'asset' => 'ev-market',
                'alt' => 'Indonesia EV Radar EV Charge ID',
            ],
        ];

        $productTourAssets = collect($productTourFeatures)
            ->mapWithKeys(fn (array $feature) => [
                $feature['asset'] => [
                    'png' => asset("images/product-tour/{$feature['asset']}.png"),
                    'webp' => asset("images/product-tour/{$feature['asset']}.webp"),
                ],
            ])
            ->all();

        // FAQ disusun dari search intent nyata pengguna EV Indonesia di Google
        // ("SPKLU terdekat", "tarif SPKLU", "SOH baterai", dst.) — setiap jawaban
        // mengikat pertanyaan itu ke fitur aplikasi yang sesuai. JSON-LD FAQPage
        // memakai array yang sama sehingga markup dan data selalu sinkron.
        $productTourFaqs = [
            [
                'question' => 'Di mana lokasi SPKLU terdekat?',
                'answer' => 'EV Charge ID menyediakan peta SPKLU dengan pencarian dan penanda jumlah titik di tiap area, sehingga Anda dapat melihat pilihan titik isi di sekitar lokasi atau rute Anda tanpa membuka beberapa aplikasi sekaligus.',
            ],
            [
                'question' => 'Berapa tarif charging di SPKLU?',
                'answer' => 'Setiap provider menetapkan tarif dan biaya admin yang berbeda. Di aplikasi, daftar provider beserta tarifnya tersedia dalam satu tempat sehingga perbandingan bisa dilakukan sebelum Anda berangkat.',
            ],
            [
                'question' => 'Apakah charging mobil listrik lebih hemat daripada bensin?',
                'answer' => 'Jawabannya bergantung pada tarif listrik dan pola berkendara Anda. EV Charge ID mencatat setiap sesi charging — energi, durasi, dan biaya — sehingga pengeluaran riil dapat dilihat dari riwayat Anda sendiri, bukan dari perkiraan umum.',
            ],
            [
                'question' => 'Bagaimana cara mengecek kesehatan baterai mobil listrik (SOH)?',
                'answer' => 'State of Health (SOH) menggambarkan kondisi baterai dibandingkan kapasitas awalnya. My EV di EV Charge ID menampilkan informasi kendaraan beserta SOH sehingga perubahannya bisa dipantau dari waktu ke waktu.',
            ],
            [
                'question' => 'Bagaimana merencanakan perjalanan jauh dengan mobil listrik?',
                'answer' => 'Perjalanan jauh dengan EV perlu memperhitungkan titik isi di sepanjang rute. Trip Planner membantu menyiapkan charging stop dan kebutuhan energi sebelum Anda berangkat.',
            ],
            [
                'question' => 'Bagaimana mengetahui efisiensi mobil listrik saya?',
                'answer' => 'Efisiensi EV umumnya dinyatakan dalam km per kWh. Dari sesi charging yang tercatat, Charging Analytics menampilkan pola biaya dan efisiensi penggunaan kendaraan Anda.',
            ],
            [
                'question' => 'Bagaimana perkembangan pasar mobil listrik di Indonesia?',
                'answer' => 'Tab EV Market merangkum pangsa pasar, tren penjualan bulanan, dan katalog kendaraan listrik di Indonesia dalam satu tampilan.',
            ],
            [
                'question' => 'Aplikasi apa yang cocok untuk pendamping mobil listrik di Indonesia?',
                'answer' => 'EV Charge ID menggabungkan peta SPKLU, pencatatan sesi charging, analitik biaya, kesehatan baterai, hingga insight OBD dalam satu aplikasi — dibuat untuk pemilik kendaraan listrik di Indonesia.',
            ],
        ];

        return view('layouts.ev.product-tour', compact('productTourFeatures', 'productTourAssets', 'productTourFaqs'));
    }

    public function plnMap()
    {
        $activeChargerValues = $this->activeChargerValues();

        $plnLocations = PlnChargerLocation::with([
            'provider',
            'locationCategory',
            'plnChargerLocationDetails' => function ($query) use ($activeChargerValues) {
                $query->whereIn('is_active_charger', $activeChargerValues);
            },
            'plnChargerLocationDetails.chargerCategory',
            'plnChargerLocationDetails.merkCharger',
            'plnChargerLocationDetails.chargingType',
        ])
            ->whereHas('plnChargerLocationDetails', function ($query) use ($activeChargerValues) {
                $query->whereIn('is_active_charger', $activeChargerValues);
            })
            ->get();

        $providers = Provider::all();
        $chargingTypes = ChargingType::all();
        $locationCategories = LocationCategory::all();
        $kategoriTols = $plnLocations
            ->pluck('kategori_tol')
            ->filter()
            ->unique()
            ->sort()
            ->values();
        $evYoutubeVideoId = config('services.youtube.ev_video_id');

        return view('layouts.ev.pln-map', compact(
            'plnLocations',
            'providers',
            'chargingTypes',
            'locationCategories',
            'kategoriTols',
            'evYoutubeVideoId'
        ));
    }

    public function filterPlnLocations(Request $request, ?string $chargingType = null, ?string $locationCategory = null)
    {
        $activeChargerValues = $this->activeChargerValues();

        $query = PlnChargerLocation::with([
            'provider',
            'locationCategory',
            'plnChargerLocationDetails' => function ($detailQuery) use ($activeChargerValues, $chargingType) {
                $detailQuery->whereIn('is_active_charger', $activeChargerValues);

                if ($chargingType) {
                    $detailQuery->where('charging_type_id', $chargingType);
                }
            },
            'plnChargerLocationDetails.chargerCategory',
            'plnChargerLocationDetails.merkCharger',
            'plnChargerLocationDetails.chargingType',
        ])
            ->whereHas('plnChargerLocationDetails', function ($detailQuery) use ($activeChargerValues, $chargingType) {
                $detailQuery->whereIn('is_active_charger', $activeChargerValues);

                if ($chargingType) {
                    $detailQuery->where('charging_type_id', $chargingType);
                }
            });

        if ($locationCategory) {
            $query->where('location_category_id', $locationCategory);
        }

        if ($request->filled('kategori_tol')) {
            $query->where('kategori_tol', $request->input('kategori_tol'));
        }

        return response()->json($query->get());
    }

    private function activeChargerValues(): array
    {
        return ['Y', 'y', '1', 1, true, 'true', 'TRUE', 'aktif', 'Aktif', 'AKTIF'];
    }

    public function map()
    {
        $chargerLocations = ChargerLocation::with([
            'provider',
            'city',
            'chargers.powerCharger',
            'chargers.currentCharger',
            'chargers.typeCharger',
            'user' // Tambahkan ini untuk memuat relasi user
        ])
            ->where('location_on', ['1', '3'])
            ->where('status', '<>', 3)  // Tambahkan kondisi ini
            ->get();

        $providers = Provider::has('chargerLocations')->orderBy('name', 'asc')->get();
        $currentChargers = CurrentCharger::orderBy('name', 'asc')->get();
        $chargingTypes = ChargingType::all(); // Add this line to fix the undefined variable error
        $locationCategories = LocationCategory::all(); // Also add location categories for consistency

        return view('layouts.ev.map', compact('chargerLocations', 'providers', 'currentChargers', 'chargingTypes', 'locationCategories'));
    }

    public function providers(Request $request)
    {
        $query = Provider::query()
            ->where('status', 1)  // Hanya provider dengan status aktif
            ->where('public', 1)  // Hanya provider yang bersifat publik
            ->withCount('chargerLocations');  // Menambahkan hitungan charger_locations

        if ($request->search) {
            $query->where('name', 'like', "%{$request->search}%");
        }

        // Jika tidak ada pencarian atau pengurutan yang diminta, urutkan berdasarkan jumlah lokasi terbanyak
        if (!$request->search && !$request->sort) {
            $providers = $query->orderByDesc('charger_locations_count')->get();
        } else {
            // Jika ada pencarian atau pengurutan, gunakan logika yang sudah ada
            $providers = $query->when($request->sort, function ($query, $sort) use ($request) {
                $query->orderBy($sort, $request->direction ?? 'asc');
            })->get();
        }

        return view('layouts.ev.providers', compact('providers'));
    }

    public function products()
    {
        $products = Product::where('online_category_id', '31')->orderBy('name', 'asc')->get();
        return view('layouts.ev.products', compact('products'));
    }

    public function contact()
    {
        return view('layouts.ev.contact');
    }

    public function training()
    {
        return view('layouts.ev.training');
    }

    public function chargers(Request $request)
    {
        $query = Charger::with(['chargerLocation.province', 'chargerLocation.city', 'powerCharger', 'currentCharger', 'typeCharger', 'merkCharger', 'chargerLocation.provider'])
            ->whereHas('chargerLocation', function ($q) {
                $q->whereIn('location_on', [1, 3])
                    ->where('status', 2);
            });

        // Jika semua filter kosong, anggap sebagai reset filter
        $allFiltersEmpty = !$request->filled('search') &&
            !$request->filled('province') &&
            !$request->filled('city') &&
            !$request->filled('current') &&
            !$request->filled('type') &&
            !$request->filled('power') &&
            !$request->filled('provider') &&
            !$request->filled('rest_area');

        if (!$allFiltersEmpty) {
            // Aplikasikan filter hanya jika ada filter yang diisi
            // ... kode filter lainnya ...
        }

        // Logika pencarian
        if ($request->has('search')) {
            $searchTerm = $request->input('search');
            $query->whereHas('chargerLocation', function ($q) use ($searchTerm) {
                $q->where('name', 'LIKE', "%{$searchTerm}%")
                    ->where('status', 2); // Pastikan kondisi status = 2 juga diterapkan saat pencarian
            });
        }

        // Logika filter
        if ($request->filled('province')) {
            $query->whereHas('chargerLocation.province', function ($q) use ($request) {
                $q->where('id', $request->input('province'));
            });
        }

        if ($request->filled('city')) {
            $query->whereHas('chargerLocation.city', function ($q) use ($request) {
                $q->where('id', $request->input('city'));
            });
        }

        if ($request->filled('power')) {
            $query->where('power_charger_id', $request->input('power'));
        }

        if ($request->filled('current')) {
            $query->where('current_charger_id', $request->input('current'));
        }

        if ($request->filled('type')) {
            $query->where('type_charger_id', $request->input('type'));
        }

        if ($request->filled('provider')) {
            $query->whereHas('chargerLocation.provider', function ($q) use ($request) {
                $q->where('id', $request->input('provider'));
            });
        }

        if ($request->filled('rest_area')) {
            $query->whereHas('chargerLocation', function ($q) use ($request) {
                $q->where('is_rest_area', $request->input('rest_area'));
            });
        }

        // Logika pengurutan
        $sort = $request->input('sort', 'location');
        $direction = $request->input('direction', 'asc');

        switch ($sort) {
            case 'location':
                $query->join('charger_locations', 'chargers.charger_location_id', '=', 'charger_locations.id')
                    ->orderBy('charger_locations.name', $direction);
                break;
            case 'province':
                $query->join('charger_locations', 'chargers.charger_location_id', '=', 'charger_locations.id')
                    ->join('provinces', 'charger_locations.province_id', '=', 'provinces.id')
                    ->orderBy('provinces.name', $direction);
                break;
            case 'city':
                $query->join('charger_locations', 'chargers.charger_location_id', '=', 'charger_locations.id')
                    ->join('cities', 'charger_locations.city_id', '=', 'cities.id')
                    ->orderBy('cities.name', $direction);
                break;
            case 'power':
                $query->join('power_chargers', 'chargers.power_charger_id', '=', 'power_chargers.id')
                    ->orderBy('power_chargers.name', $direction);
                break;
            case 'current':
                $query->join('current_chargers', 'chargers.current_charger_id', '=', 'current_chargers.id')
                    ->orderBy('current_chargers.name', $direction);
                break;
            case 'type':
                $query->join('type_chargers', 'chargers.type_charger_id', '=', 'type_chargers.id')
                    ->orderBy('type_chargers.name', $direction);
                break;
            case 'provider':
                $query->join('charger_locations', 'chargers.charger_location_id', '=', 'charger_locations.id')
                    ->join('providers', 'charger_locations.provider_id', '=', 'providers.id')
                    ->orderBy('providers.name', $direction);
                break;
            case 'rest_area':
                $query->join('charger_locations', 'chargers.charger_location_id', '=', 'charger_locations.id')
                    ->orderBy('charger_locations.is_rest_area', $direction);
                break;
            case 'usage':
                $query->withCount('charges')
                    ->orderBy('charges_count', $direction);
                break;
            default:
                $query->orderBy('id', $direction);
        }

        $chargers = $query->paginate(10)->appends($request->except('page'));

        // Ambil data untuk filter
        $provinces = Province::orderBy('name')->get();
        $cities = collect();

        if ($request->filled('province')) {
            $cities = City::where('province_id', $request->input('province'))->orderBy('name')->get();
        }

        $powerChargers = PowerCharger::orderBy('name')->get();
        $currentChargers = CurrentCharger::orderBy('name')->get();
        $typeChargers = TypeCharger::orderBy('name')->get();
        $providers = Provider::orderBy('name')->get();

        $currentChargers = CurrentCharger::orderBy('name')->get();
        $typeChargers = collect();
        $powerChargers = collect();

        if ($request->filled('current')) {
            $typeChargers = TypeCharger::where('current_charger_id', $request->input('current'))->orderBy('name')->get();
        }

        if ($request->filled('type')) {
            $powerChargers = PowerCharger::where('type_charger_id', $request->input('type'))->orderBy('name')->get();
        }

        return view('layouts.ev.chargers', compact('chargers', 'provinces', 'cities', 'powerChargers', 'currentChargers', 'typeChargers', 'providers'));
    }

    public function getCities(Request $request)
    {
        $cities = City::where('province_id', $request->province_id)
            ->orderBy('name')
            ->get();

        return response()->json($cities);
    }

    public function getTypeChargers(Request $request)
    {
        $typeChargers = TypeCharger::where('current_charger_id', $request->current_id)
            ->orderBy('name')
            ->get();

        return response()->json($typeChargers);
    }

    public function getPowerChargers(Request $request)
    {
        $powerChargers = PowerCharger::where('type_charger_id', $request->type_id)
            ->orderBy('name')
            ->get();

        return response()->json($powerChargers);
    }

    public function getProviderDetails(Provider $provider)
    {
        if ($provider->status != 1 || $provider->public != 1) {
            return response()->json(['error' => 'Provider details are not available'], 403);
        }

        return response()->json([
            'name' => $provider->name,
            'contact' => $provider->contact,
            'email' => $provider->email,
            'web' => $provider->web,
            'google' => $provider->google,
            'ios' => $provider->ios,
            'image' => $provider->image ?: null,
            'price' => $provider->price,
            'tax' => $provider->tax,
            'admin_fee' => $provider->admin_fee,
        ]);
    }

    public function plnChargers()
    {
        $plnChargerDetails = PlnChargerLocationDetail::with([
            // 'provider',
            // 'locationCategory',
            // 'plnChargerLocationDetails',
            // 'plnChargerLocationDetails.chargerCategory',
            // 'plnChargerLocationDetails.merkCharger',
        ])
        ->paginate(10);

        return view('layouts.ev.pln-chargers', compact('plnChargerDetails'));
    }

    public function searchAddress(Request $request)
    {
        $request->validate([
            'address' => 'required|string|max:255',
        ]);

        $geocodingService = new GeocodingService();
        $coordinates = $geocodingService->geocodeAddress($request->address);

        if ($coordinates) {
            return response()->json([
                'success' => true,
                'data' => $coordinates
            ]);
        } else {
            return response()->json([
                'success' => false,
                'message' => 'Address not found'
            ], 404);
        }
    }

    public function findNearbyChargers(Request $request)
    {
        $request->validate([
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'radius' => 'nullable|numeric|min:1|max:50', // in kilometers
        ]);

        $latitude = $request->latitude;
        $longitude = $request->longitude;
        $radius = $request->radius ?? 10; // default to 10 km if not provided

        $nearbyChargers = ChargerLocation::with([
            'provider',
            'city',
            'chargers.powerCharger',
            'chargers.currentCharger',
            'chargers.typeCharger',
            'user'
        ])
        ->where('location_on', ['1', '3'])
        ->where('status', '<>', 3)
        ->near($latitude, $longitude, $radius)
        ->get();

        return response()->json([
            'success' => true,
            'data' => $nearbyChargers
        ]);
    }

    public function showFindNearbyChargers()
    {
        return view('layouts.ev.find-nearby-chargers');
    }
}

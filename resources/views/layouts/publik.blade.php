<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('judul', 'Beranda') | SIAP PELALAWAN</title>
    @vite(['resources/js/app.js'])
</head>

<body class="d-flex flex-column min-vh-100 bg-light">

    <nav class="navbar navbar-expand-lg navbar-dark siap-navbar no-print">
        <div class="container">
            <a class="navbar-brand fw-bold lh-sm" href="{{ route('beranda') }}">
                SIAP PELALAWAN
                <small class="d-block fw-normal siap-sub">Kelurahan Pelalawan</small>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menuUtama"
                aria-controls="menuUtama" aria-expanded="false" aria-label="Buka menu">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="menuUtama">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('beranda') ? 'active' : '' }}"
                            href="{{ route('beranda') }}">Beranda</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('layanan.*', 'pengajuan.*') ? 'active' : '' }}"
                            href="{{ route('layanan.index') }}">Layanan</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('lacak.*') ? 'active' : '' }}"
                            href="{{ route('lacak.form') }}">Lacak Pengajuan</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <main class="flex-grow-1">
        @yield('isi')
    </main>

    <footer class="bg-dark text-white-50 py-4 mt-5 no-print">
        <div class="container small">
            <strong class="text-white">SIAP PELALAWAN</strong>, Sistem Informasi Administrasi Kependudukan
            Kelurahan Pelalawan. Prototipe proyek PBL. Penerbitan surat tetap mengikuti prosedur resmi kelurahan.
        </div>
    </footer>

    @stack('scripts')
</body>

</html>

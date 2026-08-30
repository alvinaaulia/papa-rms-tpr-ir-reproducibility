<div class="main-sidebar sidebar-style-2">
    <aside id="sidebar-wrapper">
        <style>
            .main-sidebar #sidebar-wrapper {
                padding-top: 18px !important;
            }

            .papa-brand {
                display: inline-flex;
                align-items: center;
                gap: 10px;
                font-weight: 800;
                color: #d61c4e !important;
                letter-spacing: .2px;
            }

            .papa-brand .papa-brand-icon {
                width: 41px;
                height: 41px;
                border-radius: 6px;
                background: #d61c4e;
                color: #fff;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                font-size: 14px;
                position: relative;
                overflow: hidden;
            }

            .papa-brand .papa-brand-icon .papa-gear {
                position: absolute;
                display: block;
                line-height: 1;
            }

            .papa-brand .papa-brand-icon .papa-gear-1 {
                font-size: 18px;
                left: 5px;
                top: 13px;
                transform: rotate(25deg);
            }

            .papa-brand .papa-brand-icon .papa-gear-2 {
                font-size: 13px;
                left: 23px;
                top: 6px;
                transform: rotate(-10deg);
            }

            .papa-brand .papa-brand-icon .papa-gear-3 {
                font-size: 10px;
                right: 6px;
                bottom: 7px;
                transform: rotate(15deg);
            }

            .papa-brand .papa-brand-text {
                font-size: 44px;
                line-height: 1;
            }

            .main-sidebar #sidebar-wrapper .sidebar-brand,
            .main-sidebar #sidebar-wrapper .sidebar-brand.sidebar-brand-sm {
                height: auto !important;
                line-height: normal !important;
                padding-top: 14px !important;
                padding-bottom: 14px !important;
            }

            .main-sidebar #sidebar-wrapper .sidebar-brand {
                margin-top: 0;
                margin-bottom: 16px !important;
            }

            .sidebar-brand-sm .papa-brand .papa-brand-icon {
                flex: 0 0 32px;
                width: 32px;
                height: 32px;
                border-radius: 6px;
            }

            .sidebar-brand-sm .papa-brand {
                width: 100%;
                justify-content: center;
                gap: 0;
            }

            .sidebar-brand-sm .papa-brand .papa-gear-1 {
                left: 4px;
                top: 10px;
                font-size: 14px;
            }

            .sidebar-brand-sm .papa-brand .papa-gear-2 {
                left: 18px;
                top: 5px;
                font-size: 10px;
            }

            .sidebar-brand-sm .papa-brand .papa-gear-3 {
                right: 5px;
                bottom: 5px;
                font-size: 8px;
            }

            .main-sidebar #sidebar-wrapper .sidebar-menu {
                padding: 0 0 12px;
            }

            .main-sidebar.sidebar-style-2 #sidebar-wrapper ul.sidebar-menu>li:not(.menu-header) {
                margin-bottom: 0.35rem !important;
            }

            .main-sidebar.sidebar-style-2 #sidebar-wrapper .sidebar-menu li.menu-header {
                margin: 1rem 12px 10px;
                padding: 0;
                font-size: 11px;
                font-weight: 700;
                letter-spacing: .08em;
                text-transform: uppercase;
                color: #9aa3b2;
            }

            .main-sidebar #sidebar-wrapper .sidebar-menu li>a,
            .main-sidebar #sidebar-wrapper .sidebar-menu li>a.nav-link,
            .main-sidebar #sidebar-wrapper .sidebar-menu li>a.nav-link.has-dropdown {
                display: flex !important;
                align-items: center !important;
                gap: 12px !important;
                min-height: 40px !important;
                padding: 6px 12px 6px 16px !important;
                margin-left: 10px !important;
                margin-right: 10px !important;
                width: calc(100% - 20px) !important;
                box-sizing: border-box;
                border-radius: 7px;
            }

            .main-sidebar #sidebar-wrapper .sidebar-menu li>a i {
                flex: 0 0 20px !important;
                width: 20px !important;
                min-width: 20px !important;
                height: 20px !important;
                font-size: 14px !important;
                line-height: 1 !important;
                display: inline-flex !important;
                align-items: center !important;
                justify-content: center !important;
                margin-right: 0 !important;
            }

            .main-sidebar #sidebar-wrapper .sidebar-menu li>a span {
                display: block;
                margin: 0 !important;
                line-height: 1.2;
                width: auto !important;
            }

            .main-sidebar #sidebar-wrapper .sidebar-menu li>a:hover {
                background: #f1f3f5;
            }

            .main-sidebar #sidebar-wrapper .sidebar-menu li.active>a,
            .main-sidebar #sidebar-wrapper .sidebar-menu li.force-active>a {
                background: #d61c4e !important;
                color: #fff !important;
                font-weight: 600;
            }

            .main-sidebar #sidebar-wrapper .sidebar-menu li.active>a i,
            .main-sidebar #sidebar-wrapper .sidebar-menu li.active>a span,
            .main-sidebar #sidebar-wrapper .sidebar-menu li.force-active>a i,
            .main-sidebar #sidebar-wrapper .sidebar-menu li.force-active>a span {
                color: #fff !important;
            }

            .main-sidebar #sidebar-wrapper .sidebar-menu li ul.dropdown-menu li {
                margin-bottom: 2px;
            }

            .main-sidebar #sidebar-wrapper .sidebar-menu li ul.dropdown-menu li>a {
                display: flex;
                align-items: center;
                min-height: 36px !important;
                padding: 4px 12px 4px 46px !important;
                line-height: 1.2 !important;
                font-size: 13px;
            }

            body.sidebar-mini .main-sidebar #sidebar-wrapper {
                width: 65px;
                overflow: visible;
            }

            body.sidebar-mini .main-sidebar #sidebar-wrapper .sidebar-brand {
                display: none;
            }

            body.sidebar-mini .main-sidebar #sidebar-wrapper .sidebar-brand.sidebar-brand-sm {
                display: block;
                margin-bottom: 8px !important;
                padding: 10px 0 !important;
            }

            body.sidebar-mini .main-sidebar #sidebar-wrapper .sidebar-menu {
                padding: 0 0 12px;
            }

            body.sidebar-mini .main-sidebar.sidebar-style-2 #sidebar-wrapper .sidebar-menu>li {
                position: relative;
                margin: 0 !important;
                padding: 4px 10px !important;
            }

            body.sidebar-mini .main-sidebar.sidebar-style-2 #sidebar-wrapper .sidebar-menu>li.menu-header {
                height: 8px;
                margin: 0 !important;
                padding: 0 !important;
                font-size: 0 !important;
                line-height: 0;
                overflow: hidden;
            }

            body.sidebar-mini .main-sidebar #sidebar-wrapper .sidebar-menu>li>a,
            body.sidebar-mini .main-sidebar #sidebar-wrapper .sidebar-menu>li>a.nav-link,
            body.sidebar-mini .main-sidebar #sidebar-wrapper .sidebar-menu>li>a.nav-link.has-dropdown {
                justify-content: center !important;
                gap: 0 !important;
                width: 45px !important;
                min-height: 42px !important;
                margin: 0 !important;
                padding: 0 !important;
                border-radius: 8px;
            }

            body.sidebar-mini .main-sidebar #sidebar-wrapper .sidebar-menu>li>a span {
                display: none !important;
            }

            body.sidebar-mini .main-sidebar #sidebar-wrapper .sidebar-menu>li>a i {
                flex: 0 0 20px !important;
                width: 20px !important;
                min-width: 20px !important;
                height: 20px !important;
                margin: 0 !important;
                font-size: 15px !important;
            }

            body.sidebar-mini .main-sidebar #sidebar-wrapper .sidebar-menu>li>a.has-dropdown:after {
                content: none !important;
            }

            body.sidebar-mini .main-sidebar #sidebar-wrapper .sidebar-menu>li>ul.dropdown-menu {
                left: 55px;
                top: 4px;
                width: 220px;
                padding: 8px 0;
                border-radius: 8px;
                box-shadow: 0 8px 24px rgba(15, 23, 42, 0.12);
            }

            body.sidebar-mini .main-sidebar #sidebar-wrapper .sidebar-menu>li>ul.dropdown-menu li>a {
                width: calc(100% - 16px) !important;
                min-height: 38px !important;
                margin: 0 8px !important;
                padding: 7px 12px !important;
                border-radius: 6px;
            }
        </style>
        <div class="sidebar-brand">
            <a href="{{ route('hrd.dashboard') }}" class="papa-brand">
                <span class="papa-brand-icon">
                    <i class="fa-solid fa-gear papa-gear papa-gear-1" aria-hidden="true"></i>
                    <i class="fa-solid fa-gear papa-gear papa-gear-2" aria-hidden="true"></i>
                    <i class="fa-solid fa-gear papa-gear papa-gear-3" aria-hidden="true"></i>
                </span>
                <span class="papa-brand-text">PAPA</span>
            </a>
        </div>
        <div class="sidebar-brand sidebar-brand-sm">
            <a href="{{ route('hrd.dashboard') }}" class="papa-brand">
                <span class="papa-brand-icon">
                    <i class="fa-solid fa-gear papa-gear papa-gear-1" aria-hidden="true"></i>
                    <i class="fa-solid fa-gear papa-gear papa-gear-2" aria-hidden="true"></i>
                    <i class="fa-solid fa-gear papa-gear papa-gear-3" aria-hidden="true"></i>
                </span>
            </a>
        </div>
        @php
            $rmsActive = Request::is('hrd/rate-key-catalog*')
                || Request::is('hrd/rate-settings*')
                || Request::is('hrd/work-schedule-settings*')
                || Request::is('hrd/tax*')
                || Request::is('hrd/components*')
                || Request::is('hrd/rules*')
                || Request::is('hrd/audit-trail*');
        @endphp
        <ul class="sidebar-menu">
            <li class="menu-header">Dashboard</li>
            <li class="nav-item {{ Request::routeIs('hrd.dashboard') ? 'active' : '' }}">
                <a href="{{ route('hrd.dashboard') }}" class="nav-link"><i
                        class="fas fa-home"></i><span>Dashboard</span></a>
            </li>

            <li class="menu-header">Data Master</li>
            <li class="nav-item dropdown {{ Request::is('hrd/data-employees') ? 'active' : '' }}">
                <a href="" class="nav-link has-dropdown" data-toggle="dropdown"><i class="fa fa-users"
                        aria-hidden="true"></i><span>Karyawan</span></a>
                <ul class="dropdown-menu">
                    <li class="{{ Request::is('hrd/data-employees') ? 'active' : '' }}">
                        <a class="nav-link" href="{{ route('data-employees-hrd') }}">Melihat Data Karyawan</a>
                    </li>

                    <li class="{{ Request::is('hrd/add-employees') ? 'active' : '' }}">
                        <a class="nav-link" href="{{ route('add-employees-hrd') }}">Menambah Karyawan</a>
                    </li>
                </ul>
            </li>


            <li class="menu-header">Operasional</li>
            <li class="{{ Request::is('hrd/work-schedule-settings*') ? 'active' : '' }}">
                <a href="{{ route('hrd.work-schedule-settings.edit') }}" class="nav-link">
                    <i class="fas fa-clock"></i><span> Jam Kerja </span>
                </a>
            </li>
            <li class="{{ Request::is('hrd/presence') ? 'active' : '' }}">
                <a href="{{ route('presence-hrd') }}" class="nav-link">
                    <i class="fas fa-pen"></i><span>Absensi</span>
                </a>
            </li>
            <li class="{{ Request::is('hrd/leave-histories-hrd') ? 'active' : '' }}">
                <a href="{{ route('leave-histories-hrd') }}" class="nav-link">
                    <i class="fas fa-clipboard"></i><span>Cuti</span>
                </a>
            </li>

            <li class="{{ Request::is('hrd/daily-activity-history') ? 'active' : '' }}">
                <a href="{{ route('daily-activity-history-hrd') }}" class="nav-link">
                    <i class="fas fa-book"></i><span>Kegiatan Harian PM</span>
                </a>
            </li>

            <li class="{{ Request::is('hrd/projects') ? 'active' : '' }}">
                <a href="{{ route('projects-hrd') }}" class="nav-link">
                    <i class="fas fa-diagram-project"></i><span> Proyek </span>
                </a>
            </li>

            <li class="nav-item dropdown {{ Request::is('hrd/employment-contract') ? 'active' : '' }}">
                <a href="" class="nav-link has-dropdown" data-toggle="dropdown"><i
                        class="fas fa-book"></i><span>Kontrak Kerja</span></a>
                <ul class="dropdown-menu">
                    <li class="{{ Request::is('hrd/add-employment-contract-hrd') ? 'active' : '' }}">
                        <a class="nav-link" href="{{ route('add-employment-contract-hrd') }}">Tambah Kontrak Kerja</a>
                    </li>
                    <li class="{{ Request::is('hrd/employment-contract-hrd') ? 'active' : '' }}">
                        <a class="nav-link" href="{{ route('employment-contract-hrd') }}">Riwayat Kontrak
                            Kerja</a>
                    </li>

                </ul>
            </li>

			<li class="menu-header">Persetujuan</li>
            <li class="{{ Request::is('hrd/leave-approval') ? 'active' : '' }}">
                <a href="{{ route('leave-approval-hrd') }}" class="nav-link">
                    <i class="fas fa-newspaper"></i><span> Persetujuan Cuti </span>
                </a>
            </li>
            <li class="{{ Request::is('hrd/overtime-approval') ? 'active' : '' }}">
                <a href="{{ route('overtime-approval-hrd') }}" class="nav-link">
                    <i class="fas fa-calendar"></i><span> Persetujuan Lembur </span>
                </a>
            </li>

            <li class="menu-header">RMS</li>
            <li class="{{ Request::is('hrd/rms') ? 'active' : '' }}">
                <a href="{{ route('hrd.rms.index') }}" class="nav-link">
                    <i class="fas fa-compass"></i><span> Panduan RMS </span>
                </a>
            </li>
            <li class="{{ Request::is('hrd/rate-key-catalog*') ? 'active' : '' }}">
                <a href="{{ route('hrd.rate-key-catalog') }}" class="nav-link">
                    <i class="fas fa-key"></i><span> Katalog Kunci Tarif </span>
                </a>
            </li>
            <li class="{{ Request::is('hrd/rate-settings*') ? 'active' : '' }}">
                <a href="{{ route('hrd.rate-settings') }}" class="nav-link">
                    <i class="fas fa-coins"></i><span> Master Tarif </span>
                </a>
            </li>
            <li class="{{ Request::is('hrd/tax*') ? 'active' : '' }}">
                <a href="{{ route('hrd.tax') }}" class="nav-link">
                    <i class="fas fa-receipt"></i><span> Kelola Pajak </span>
                </a>
            </li>
            <li class="{{ Request::is('hrd/components*') ? 'active' : '' }}">
                <a href="{{ route('hrd.components') }}" class="nav-link">
                    <i class="fas fa-cubes"></i><span> Komponen Gaji </span>
                </a>
            </li>
            <li class="{{ Request::is('hrd/rules') ? 'active' : '' }}">
                <a href="{{ route('hrd.rules') }}" class="nav-link">
                    <i class="fas fa-sitemap"></i><span> Repositori Aturan </span>
                </a>
            </li>
            <li class="{{ Request::is('hrd/rules/evaluation-report') ? 'active' : '' }}">
                <a href="{{ route('hrd.rules.evaluation-report') }}" class="nav-link">
                    <i class="fas fa-chart-simple"></i><span> Evaluasi Aturan Gaji </span>
                </a>
            </li>
            <li class="{{ Request::is('hrd/audit-trail') ? 'active' : '' }}">
                <a href="{{ route('hrd.audit-trail') }}" class="nav-link">
                    <i class="fas fa-clock-rotate-left"></i><span> Audit Trail </span>
                </a>
            </li>

            {{-- <li class="{{ Request::is('hrd/employment-contract') ? 'active' : '' }}">
                <a href="{{ route('employment-contract-hrd') }}" class="nav-link">
                    <i class="fas fa-handshake"></i><span>Kontrak Kerja</span>
                </a>
            </li> --}}

                        <li class="menu-header">Penggajian</li>
            <li class="{{ Request::is('hrd/payslip') ? 'active' : '' }}">
                <a href="{{ route('hrd.payslip') }}" class="nav-link">
                    <i class="fas fa-calendar"></i><span> Slip Gaji </span>
                </a>
            </li>

            <li class="menu-header">Laporan</li>
            <li class="{{ Request::is('hrd/presence-recap') ? 'active' : '' }}">
                <a href="{{ route('presence-recap-hrd') }}" class="nav-link">
                    <i class="fas fa-file-circle-check"></i><span> Rekap Absensi </span>
                </a>
            </li>
            {{-- <li class="{{ Request::is('hrd/daily-activity-report') ? 'active' : '' }}">
                <a href="{{ route('daily-activity-report-hrd') }}" class="nav-link">
                    <i class="fas fa-file"></i><span> Kegiatan Harian </span>
                </a>
            </li> --}}
            <li class="{{ Request::is('hrd/performance-report') ? 'active' : '' }}">
                <a href="{{ route('performance-report-hrd') }}" class="nav-link">
                    <i class="fas fa-chart-line"></i><span> Kinerja </span>
                </a>
            </li>

            <li class="menu-header">Profil</li>
            <li class="nav-item">
                <a href="{{ route('profile-hrd') }}" class="nav-link">
                    <i class="fas fa-user"></i> <span> Profil </span>
                </a>
            </li>
        </ul>
    </aside>
</div>

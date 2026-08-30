<div class="main-sidebar sidebar-style-2 director-sidebar">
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
            .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu {
                --sidebar-item-inset-x: 10px;
                --sidebar-item-padding-x: 12px;
                --sidebar-icon-size: 22px;
                --sidebar-icon-gap: 10px;
                padding: 0 0 12px;
            }
            .main-sidebar.director-sidebar.sidebar-style-2 #sidebar-wrapper ul.sidebar-menu > li:not(.menu-header) {
                margin: 0 0 4px !important;
            }
            .main-sidebar.director-sidebar.sidebar-style-2 #sidebar-wrapper .sidebar-menu li.menu-header {
                margin: 14px var(--sidebar-item-inset-x) 8px;
                padding: 0 0 0 2px;
                font-size: 11px;
                font-weight: 700;
                letter-spacing: .08em;
                text-transform: uppercase;
                color: #9aa3b2;
                line-height: 1.2;
            }
            .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu li > a,
            .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu li > a.nav-link,
            .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu li > a.nav-link.has-dropdown {
                display: flex !important;
                align-items: center !important;
                justify-content: flex-start !important;
                gap: var(--sidebar-icon-gap) !important;
                min-height: 40px !important;
                padding: 8px var(--sidebar-item-padding-x) !important;
                margin-left: var(--sidebar-item-inset-x) !important;
                margin-right: var(--sidebar-item-inset-x) !important;
                width: calc(100% - (var(--sidebar-item-inset-x) * 2)) !important;
                box-sizing: border-box;
                border-radius: 8px;
                text-align: left;
            }
            .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu li > a.has-dropdown {
                padding-right: 32px !important;
            }
            .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu li > a.has-dropdown:after {
                right: 12px !important;
            }
            .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu li > a i {
                flex: 0 0 var(--sidebar-icon-size) !important;
                width: var(--sidebar-icon-size) !important;
                min-width: var(--sidebar-icon-size) !important;
                height: var(--sidebar-icon-size) !important;
                font-size: 14px !important;
                line-height: 1 !important;
                display: inline-flex !important;
                align-items: center !important;
                justify-content: center !important;
                margin: 0 !important;
            }
            .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu li > a span {
                display: block;
                margin: 0 !important;
                line-height: 1.25;
                width: auto !important;
            }
            .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu li > a:hover {
                background: #f1f3f5;
            }
            .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu li.active > a,
            .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu li.force-active > a {
                background: #d61c4e !important;
                color: #fff !important;
                font-weight: 600;
            }
            .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu li.active > a i,
            .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu li.active > a span,
            .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu li.force-active > a i,
            .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu li.force-active > a span {
                color: #fff !important;
            }
            .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu li ul.dropdown-menu li {
                margin-bottom: 2px;
            }
            .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu li ul.dropdown-menu li > a {
                display: flex;
                align-items: center;
                justify-content: flex-start;
                min-height: 36px !important;
                margin-left: var(--sidebar-item-inset-x) !important;
                margin-right: var(--sidebar-item-inset-x) !important;
                width: calc(100% - (var(--sidebar-item-inset-x) * 2)) !important;
                box-sizing: border-box;
                padding: 6px var(--sidebar-item-padding-x) 6px calc(var(--sidebar-item-padding-x) + var(--sidebar-icon-size) + var(--sidebar-icon-gap)) !important;
                line-height: 1.2 !important;
                font-size: 13px;
                border-radius: 7px;
            }
            body.sidebar-mini .main-sidebar.director-sidebar #sidebar-wrapper {
                width: 65px;
                overflow: visible;
            }
            body.sidebar-mini .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-brand {
                display: none;
            }
            body.sidebar-mini .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-brand.sidebar-brand-sm {
                display: block;
                margin-bottom: 8px !important;
                padding: 10px 0 !important;
            }
            body.sidebar-mini .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu {
                padding: 0 0 12px;
            }
            body.sidebar-mini .main-sidebar.director-sidebar.sidebar-style-2 #sidebar-wrapper .sidebar-menu > li {
                position: relative;
                margin: 0 !important;
                padding: 4px 10px !important;
            }
            body.sidebar-mini .main-sidebar.director-sidebar.sidebar-style-2 #sidebar-wrapper .sidebar-menu > li.menu-header {
                height: 8px;
                margin: 0 !important;
                padding: 0 !important;
                font-size: 0 !important;
                line-height: 0;
                overflow: hidden;
            }
            body.sidebar-mini .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu > li > a,
            body.sidebar-mini .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu > li > a.nav-link,
            body.sidebar-mini .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu > li > a.nav-link.has-dropdown {
                justify-content: center !important;
                gap: 0 !important;
                width: 45px !important;
                min-height: 42px !important;
                margin: 0 !important;
                padding: 0 !important;
                border-radius: 8px;
            }
            body.sidebar-mini .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu > li > a span {
                display: none !important;
            }
            body.sidebar-mini .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu > li > a i {
                flex: 0 0 20px !important;
                width: 20px !important;
                min-width: 20px !important;
                height: 20px !important;
                margin: 0 !important;
                font-size: 15px !important;
            }
            body.sidebar-mini .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu > li > a.has-dropdown:after {
                content: none !important;
            }
            body.sidebar-mini .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu > li > ul.dropdown-menu {
                left: 55px;
                top: 4px;
                width: 220px;
                padding: 8px 0;
                border-radius: 8px;
                box-shadow: 0 8px 24px rgba(15, 23, 42, 0.12);
            }
            body.sidebar-mini .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu > li > ul.dropdown-menu li > a {
                width: calc(100% - 16px) !important;
                min-height: 38px !important;
                margin: 0 8px !important;
                padding: 7px 12px !important;
                border-radius: 6px;
            }
            @media (max-width: 1024px) {
                .main-sidebar.director-sidebar #sidebar-wrapper .sidebar-menu {
                    --sidebar-item-inset-x: 8px;
                    --sidebar-item-padding-x: 11px;
                }
            }
        </style>
        <div class="sidebar-brand">
            <a href="{{ route('dashboard-director') }}" class="papa-brand">
                <span class="papa-brand-icon">
                    <i class="fa-solid fa-gear papa-gear papa-gear-1" aria-hidden="true"></i>
                    <i class="fa-solid fa-gear papa-gear papa-gear-2" aria-hidden="true"></i>
                    <i class="fa-solid fa-gear papa-gear papa-gear-3" aria-hidden="true"></i>
                </span>
                <span class="papa-brand-text">PAPA</span>
            </a>
        </div>
        <div class="sidebar-brand sidebar-brand-sm">
            <a href="{{ route('dashboard-director') }}" class="papa-brand">
                <span class="papa-brand-icon">
                    <i class="fa-solid fa-gear papa-gear papa-gear-1" aria-hidden="true"></i>
                    <i class="fa-solid fa-gear papa-gear papa-gear-2" aria-hidden="true"></i>
                    <i class="fa-solid fa-gear papa-gear papa-gear-3" aria-hidden="true"></i>
                </span>
            </a>
        </div>
        <ul class="sidebar-menu">
            <li class="menu-header">Dashboard</li>
            <li class="nav-item {{ $type_menu === 'dashboard-director' ? 'active' : '' }}">
                <a href="{{ route('dashboard-director') }}" class="nav-link"><i
                        class="fas fa-home"></i><span>Dashboard</span></a>
            </li>

            <li class="menu-header">Master Data</li>
            <li class="{{ Request::is('director/data-employees-director') ? 'active' : '' }}">
                <a href="{{ route('data-employees-director') }}" class="nav-link">
                    <i class="fa fa-users"></i><span>Karyawan</span>
                </a>
            </li>

            <li class="{{ Request::is('director/salary-grade-settings') ? 'active' : '' }}">
                <a href="{{ route('salary-grade-settings-director') }}" class="nav-link">
                    <i class="fas fa-layer-group"></i><span>Tier Gaji</span>
                </a>
            </li>

            <li class="{{ Request::is('director/data-master-payslip*') ? 'active' : '' }}">
                <a href="{{ route('data-master-payslip') }}" class="nav-link">
                    <i class="fa fa-wallet"></i><span>Master Gaji</span>
                </a>
            </li>

            {{-- <li class="{{ Request::is('director/daily-activity-types') ? 'active' : '' }}">
                <a href="{{ route('daily-activity-types') }}" class="nav-link">
                    <i class="fas fa-book"></i><span>Jenis Kegiatan Harian</span>
                </a>
            </li> --}}

            <li class="menu-header">OPERASIONAL</li>
            <li class="{{ Request::is('director/presence') ? 'active' : '' }}">
                <a href="{{ route('presence-director') }}" class="nav-link">
                    <i class="fas fa-pen" aria-hidden="true"></i><span>Absensi</span>
                </a>
            </li>

            <li class="{{ Request::is('director/daily-activity-history') ? 'active' : '' }}">
                <a href="{{ route('daily-activity-history-director') }}" class="nav-link">
                    <i class="fas fa-book"></i><span>Kegiatan Harian PM</span>
                </a>
            </li>

            <li class="{{ Request::is('director/projects') ? 'active' : '' }}">
                <a href="{{ route('projects-direktur') }}" class="nav-link">
                    <i class="fas fa-diagram-project"></i><span> Proyek </span>
                </a>
            </li>

            <li class="nav-item dropdown {{ $type_menu === 'employment-contract' ? 'active' : '' }}">
                <a href="" class="nav-link has-dropdown" data-toggle="dropdown"><i
                        class="fas fa-handshake"></i><span>Kontrak Kerja</span></a>
                <ul class="dropdown-menu">
                    <li class="{{ Request::is('director/employment-contract-approval') ? 'active' : '' }}">
                        <a class="nav-link" href="{{ route('employment-contract-approval') }}">Persetujuan Kontrak
                            Kerja</a>
                    </li>
                    <li class="{{ Request::is('director/employment-contract') ? 'active' : '' }}">
                        <a class="nav-link" href="{{ route('employment-contract') }}">Riwayat Kontrak Kerja</a>
                    </li>
                </ul>
            </li>

            <li class="menu-header">Persetujuan</li>
            <li class="{{ (Request::is('director/leave-approval*') || (Request::is('director/leave-details*') && !in_array(strtolower((string) request()->query('from', 'approval')), ['list', 'history'], true))) ? 'active' : '' }}">
                <a href="{{ route('leave-approval-director') }}" class="nav-link">
                    <i class="fas fa-newspaper" aria-hidden="true"></i><span>Persetujuan Cuti</span>
                </a>
            </li>
            <li class="{{ Request::is('director/overtime-approval*') ? 'active' : '' }}">
                <a href="{{ route('overtime-approval-director') }}" class="nav-link">
                    <i class="fas fa-calendar"></i><span>Persetujuan Lembur</span>
                </a>
            </li>
            <li class="{{ Request::is('director/tax') ? 'active' : '' }}">
                <a href="{{ route('director-tax') }}" class="nav-link">
                    <i class="fas fa-calendar"></i><span>Persetujuan Pajak</span>
                </a>
            </li>
            <li class="{{ Request::is('director/rate-settings*') ? 'active' : '' }}">
                <a href="{{ route('director-rate-settings') }}" class="nav-link">
                    <i class="fas fa-coins"></i><span>Persetujuan Tarif</span>
                </a>
            </li>
            <li class="{{ Request::is('director/rule-approvals*') ? 'active' : '' }}">
                <a href="{{ route('rule-approval-director') }}" class="nav-link">
                    <i class="fas fa-book-open"></i><span>Persetujuan Aturan</span>
                </a>
            </li>

            <li class="menu-header">PENGGAJIAN</li>
            <li class="{{ Request::is('director/payslip') ? 'active' : '' }}">
                <a href="{{ route('payslip-director') }}" class="nav-link">
                    <i class="fas fa-square-poll-horizontal"></i><span>Slip Gaji</span>
                </a>
            </li>


            <li class="menu-header">Laporan</li>
            <li class="{{ Request::is('director/presence-recap') ? 'active' : '' }}">
                <a href="{{ route('presence-recap-director') }}" class="nav-link">
                    <i class="fas fa-file-circle-check"></i><span>Rekap Absensi</span>
                </a>
            </li>

            {{-- <li class="{{ Request::is('director/daily-activity-report') ? 'active' : '' }}">
                <a href="{{ route('daily-activity-report-director') }}" class="nav-link">
                    <i class="fas fa-file"></i><span>Laporan Kegiatan Harian</span>
                </a>
            </li> --}}

            <li class="{{ Request::is('director/performance-report') ? 'active' : '' }}">
                <a href="{{ route('performance-report-director') }}" class="nav-link">
                    <i class="fas fa-chart-line"></i><span>Kinerja</span>
                </a>
            </li>
            <li class="{{ Request::is('director/rules/evaluation-report') ? 'active' : '' }}">
                <a href="{{ route('rules-evaluation-report-director') }}" class="nav-link">
                    <i class="fas fa-file-signature"></i><span>Evaluasi Aturan Gaji</span>
                </a>
            </li>
            <li class="{{ Request::is('director/audit-trail*') ? 'active' : '' }}">
                <a href="{{ route('audit-trail-director') }}" class="nav-link">
                    <i class="fas fa-clock-rotate-left"></i><span>Audit Trail</span>
                </a>
            </li>


            <li class="menu-header">Profil</li>
            <li class="{{ Request::is('director/profile-director') ? 'active' : '' }}">
                <a href="{{ route('profile-director') }}" class="nav-link">
                    <i class="fas fa-user"></i><span>Profil</span>
                </a>
            </li>
        </ul>
    </aside>
</div>
<script>
    (function() {
        var wrapper = document.getElementById('sidebar-wrapper');
        if (!wrapper) return;

        var normalize = function(path) {
            return (path || '').replace(/\/+$/, '') || '/';
        };

        var currentPath = normalize(window.location.pathname);
        var links = wrapper.querySelectorAll('.sidebar-menu a.nav-link[href]');

        links.forEach(function(link) {
            var href = link.getAttribute('href') || '';
            if (!href || href === '#' || href === '') return;
            if (href.startsWith('javascript:')) return;

            var url;
            try {
                url = new URL(href, window.location.origin);
            } catch (e) {
                return;
            }

            var linkPath = normalize(url.pathname);
            if (linkPath !== currentPath) return;

            var li = link.closest('li');
            if (li) li.classList.add('force-active');

            var parentDropdown = link.closest('ul.dropdown-menu');
            if (parentDropdown) {
                var parentLi = parentDropdown.closest('li');
                if (parentLi) parentLi.classList.add('force-active', 'active');
            }
        });
    })();
</script>

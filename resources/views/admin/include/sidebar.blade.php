@php
    /*
     * Shared admin / driver shell: sidebar + top bar.
     * Every admin page includes this file first, so the page title,
     * breadcrumb and menu state are worked out here once.
     */
    $admUser = auth()->user();
    $admType = (int) $admUser->getRawOriginal('type');   // 1 = admin, 2 = driver
    $admRoute = optional(request()->route())->getName() ?? '';

    // route-name prefix => [section title, icon]
    $admSections = [
        'admin.home'              => ['Dashboard', 'fa-chart-line'],
        'admcustomer'             => ['Customers', 'fa-users'],
        'admdriver'               => ['Drivers', 'fa-id-card'],
        'admin.dv'                => ['Driver Verification', 'fa-clipboard-check'],
        'admbook'                 => ['Bookings', 'fa-book'],
        'admcar.admdistance'      => ['Distance Pricing', 'fa-car'],
        'admcar'                  => ['Cars', 'fa-car'],
        'admfixedprice'           => ['Fixed Prices', 'fa-dollar-sign'],
        'admgallery'              => ['Gallery', 'fa-images'],
        'admblog'                 => ['Blog', 'fa-newspaper'],
        'admcontent'              => ['Content', 'fa-file-alt'],
        'admbanner'               => ['Banners', 'fa-image'],
        'admtestimonial'          => ['Testimonials', 'fa-quote-left'],
        'admin.service'           => ['Services', 'fa-cogs'],
        'admin.routehandles.faq'  => ['Route FAQs', 'fa-map-signs'],
        'admin.routehandles'      => ['Route Handles', 'fa-map-signs'],
        'admin.pagefaqs'          => ['Page FAQs', 'fa-question-circle'],
        'admholiday'              => ['Holidays', 'fa-calendar-times'],
        'admweek'                 => ['Week', 'fa-calendar-alt'],
        'driver-booking'          => ['Available Bookings', 'fa-book'],
        'driver-accepted-booking' => ['Accepted Bookings', 'fa-check-square'],
        'driver.docs'             => ['My Documents', 'fa-file-alt'],
        'driveraccount'           => ['My Account', 'fa-user'],
        'driverchangepass'        => ['Change Password', 'fa-lock'],
    ];

    $admSectionKey = null;
    foreach ($admSections as $key => $info) {
        if ($admRoute === $key || \Illuminate\Support\Str::startsWith($admRoute, $key . '.')) {
            // the list is ordered so a longer, more specific prefix is checked first where it matters
            if ($admSectionKey === null || strlen($key) > strlen($admSectionKey)) {
                $admSectionKey = $key;
            }
        }
    }

    $admTitle = $admSectionKey ? $admSections[$admSectionKey][0] : config('app.name');
    $admAction = [
        'create' => 'Add new',
        'edit'   => 'Edit',
        'show'   => 'Details',
    ][\Illuminate\Support\Str::afterLast($admRoute, '.')] ?? null;

    $admSectionUrl = null;
    if ($admSectionKey && \Illuminate\Support\Facades\Route::has($admSectionKey . '.index') && !str_contains($admSectionKey, '.admdistance') && !str_contains($admSectionKey, 'routehandles.faq')) {
        $admSectionUrl = route($admSectionKey . '.index');
    }

    // Office booking flow pages belong to Bookings.
    if (\Illuminate\Support\Str::startsWith($admRoute, ['admin.newbook.', 'admin.paylink.'])) {
        $admSectionKey = 'admbook';
        $admTitle = 'Bookings';
        $admAction = \Illuminate\Support\Str::startsWith($admRoute, 'admin.newbook.') ? 'Add new' : 'Details';
        $admSectionUrl = route('admbook.index');
    }

    $admHomeUrl = $admType === 1 ? route('admin.home') : route('driver-booking.index');
    $admInitials = collect(preg_split('/\s+/', trim($admUser->name ?? 'U')))
        ->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');

    $admNav = function (string $pattern) {
        return request()->routeIs($pattern) ? 'active' : '';
    };
    $admShellCss = public_path('admin/css/admin-shell.css');
    $admShellJs = public_path('admin/js/admin-shell.js');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta http-equiv="X-UA-Compatible" content="IE=edge">

<title>{{ $admAction ? $admAction . ' · ' : '' }}{{ $admTitle }} · {{ config('app.name') }}</title>
<link rel="icon" href="{{ url('goods/images/logo.png') }}">

<!-- Bootstrap CSS CDN -->
<link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.1.0/css/bootstrap.min.css" integrity="sha384-9gVQ4dYFwwWSjIDZnLEWnxCjeSWFphJiwGPXr1jddIhOegiu1FwO5qRGvFXOdJZ4" crossorigin="anonymous">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/4.5.2/css/bootstrap.css">
<link rel="stylesheet" href="https://cdn.datatables.net/1.10.24/css/dataTables.bootstrap4.min.css">
<!-- Our Custom CSS -->
<link rel="stylesheet" href="{{url('/admin/css/custom.css')}}">
<!-- Shared admin shell: sidebar, top bar, cards, tables, forms -->
<link rel="stylesheet" href="{{ url('/admin/css/admin-shell.css') }}?v={{ file_exists($admShellCss) ? filemtime($admShellCss) : 1 }}">

<!-- Font Awesome 5.15.4 (solid + regular + brands). Replaces 5.0.13, which
     lacked many icons the pages use (file-csv, route, grip-vertical, far ...)
     so they showed as blank "?" circles. Every 5.0 icon name still works. -->
<script defer src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/js/all.min.js" integrity="sha512-Tn2m0TIpgVyTzzvmxLNuqbSJH3JP8jm+Cy3hvHrW7ndTDcJ1w5mBiksqDBb8GpE2ksktFvDB/ykZ0mDpsZj20w==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<!-- jQuery (full build) - MUST load before Popper/Bootstrap so Bootstrap's
     plugins (.modal, .alert, ...) bind to this jQuery instance. Loading jQuery
     a second time after Bootstrap wipes those plugins and breaks the modals. -->
<script src="https://code.jquery.com/jquery-3.5.1.min.js"></script>
<!-- Popper.JS -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.14.0/umd/popper.min.js" integrity="sha384-cs/chFZiN24E4KMATLdqdvsezGxaGsi4hLGOzlXwp5UZB1LY//20VyM2taTB4QvJ" crossorigin="anonymous"></script>
<!-- Bootstrap JS -->
<script src="https://stackpath.bootstrapcdn.com/bootstrap/4.1.0/js/bootstrap.min.js" integrity="sha384-uefMccjFJAIv6A+rW+L4AHf99KvxDjWSu1z9VI8SKNVmz4sk7buKt/6v9KI65qnm" crossorigin="anonymous"></script>
<script src="https://cdn.datatables.net/1.10.24/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.10.24/js/dataTables.bootstrap4.min.js"></script>

<!-- CKEditor 5 Classic CDN -->
<script src="https://cdn.jsdelivr.net/npm/@ckeditor/ckeditor5-build-classic@35.0.1/build/ckeditor.js"></script>

<script>
    let editors = [];

    document.addEventListener("DOMContentLoaded", function () {
        // Opt a textarea out of the rich-text editor with data-no-richtext.
        const rtTargets = Array.from(document.querySelectorAll('textarea:not([data-no-richtext])'));

        rtTargets.forEach((el, index) => {
            ClassicEditor.create(el).then(editor => {
                editors[index] = editor;
            });
        });

        document.querySelector('form')?.addEventListener('submit', function () {
            editors.forEach((editor, index) => {
                if (rtTargets[index]) rtTargets[index].value = editor.getData();
            });
        });
    });
</script>

<script type="text/javascript">
    $(document).ready(function() {
        $('#sidebarCollapse').on('click', function() {
            $('#sidebar').toggleClass('active');
        });
    });

    $(document).ready(function() {
        $('#example').DataTable({
            "order": [[0, "desc"]] // 0 = first column, "desc" = descending
        });
    });
</script>

<!-- Moves each page's own action buttons and flash messages into the shared top bar -->
<script defer src="{{ url('/admin/js/admin-shell.js') }}?v={{ file_exists($admShellJs) ? filemtime($admShellJs) : 1 }}"></script>

</head>

<body class="adm-body">
    <div class="wrapper">
        <!-- Sidebar  -->
        <nav id="sidebar">
            <div class="adm-brand">
                <a href="{{ $admHomeUrl }}" class="adm-brand-logo" title="{{ config('app.name') }}">
                    <img src="{{ url('goods/images/logo.png') }}" alt="{{ config('app.name') }}">
                </a>
                <a href="{{ $admHomeUrl }}" class="adm-brand-mark" title="{{ config('app.name') }}">BN</a>
            </div>

            <ul class="list-unstyled components">
                @if($admType === 1)
                <li class="{{ $admNav('admin.home') }}">
                    <a href="{{ route('admin.home') }}"><i class="fa fa-chart-line" aria-hidden="true"></i><span>Dashboard</span></a>
                </li>

                <li class="adm-nav-heading">Operations</li>
                <li class="{{ request()->routeIs('admbook.*', 'admin.paylink.*') && !request()->routeIs('admbook.create') ? 'active' : '' }}">
                    <a href="{{ route('admbook.index') }}"><i class="fa fa-book" aria-hidden="true"></i><span>Bookings</span></a>
                </li>
                <li class="{{ request()->routeIs('admbook.create', 'admin.newbook.*') ? 'active' : '' }}">
                    <a href="{{ route('admbook.create') }}"><i class="fa fa-plus-circle" aria-hidden="true"></i><span>New Booking</span></a>
                </li>
                <li class="{{ $admNav('admcustomer.*') }}">
                    <a href="{{ route('admcustomer.index') }}"><i class="fa fa-users" aria-hidden="true"></i><span>Customers</span></a>
                </li>
                <li class="{{ $admNav('admdriver.*') }}">
                    <a href="{{ route('admdriver.index') }}"><i class="fa fa-id-card" aria-hidden="true"></i><span>Drivers</span></a>
                </li>
                <li class="{{ $admNav('admin.dv.*') }}">
                    <a href="{{ route('admin.dv.index') }}"><i class="fa fa-clipboard-check" aria-hidden="true"></i><span>Driver Verification</span></a>
                </li>

                <li class="adm-nav-heading">Fleet &amp; Pricing</li>
                <li class="{{ $admNav('admcar.*') }}">
                    <a href="{{ route('admcar.index') }}"><i class="fa fa-car" aria-hidden="true"></i><span>Cars</span></a>
                </li>
                <li class="{{ $admNav('admfixedprice.*') }}">
                    <a href="/admfixedprice"><i class="fa fa-dollar-sign" aria-hidden="true"></i><span>Fixed Prices</span></a>
                </li>

                <li class="adm-nav-heading">Website</li>
                <li class="{{ $admNav('admin.service.*') }}">
                    <a href="{{ route('admin.service.index') }}"><i class="fa fa-cogs" aria-hidden="true"></i><span>Services</span></a>
                </li>
                <li class="{{ $admNav('admin.routehandles.*') }}">
                    <a href="{{ route('admin.routehandles.index') }}"><i class="fa fa-map-signs" aria-hidden="true"></i><span>Route Handles</span></a>
                </li>
                <li class="{{ $admNav('admin.pagefaqs.*') }}">
                    <a href="{{ route('admin.pagefaqs.index') }}"><i class="fa fa-question-circle" aria-hidden="true"></i><span>Page FAQs</span></a>
                </li>
                <li class="{{ $admNav('admcontent.*') }}">
                    <a href="{{ route('admcontent.index') }}"><i class="fa fa-file-alt" aria-hidden="true"></i><span>Content</span></a>
                </li>
                <li class="{{ $admNav('admblog.*') }}">
                    <a href="{{ route('admblog.index') }}"><i class="fa fa-newspaper" aria-hidden="true"></i><span>Blog</span></a>
                </li>
                <li class="{{ $admNav('admbanner.*') }}">
                    <a href="{{ route('admbanner.index') }}"><i class="fa fa-image" aria-hidden="true"></i><span>Banners</span></a>
                </li>
                <li class="{{ $admNav('admgallery.*') }}">
                    <a href="{{ route('admgallery.index') }}"><i class="fa fa-images" aria-hidden="true"></i><span>Gallery</span></a>
                </li>
                <li class="{{ $admNav('admtestimonial.*') }}">
                    <a href="{{ route('admtestimonial.index') }}"><i class="fa fa-quote-left" aria-hidden="true"></i><span>Testimonials</span></a>
                </li>

                @elseif($admType === 2)
                @if($admUser->status == 1)
                @php
                    $ddBlockedFromJobs = app(\App\Services\DriverVerificationService::class)->blocksNewJobs($admUser);
                @endphp
                <li class="adm-nav-heading">Jobs</li>
                <li class="{{ $admNav('driver-booking.*') }}">
                    <a href="{{ route('driver-booking.index') }}">
                        <i class="fa fa-book" aria-hidden="true"></i><span>Booking</span>
                        @if($ddBlockedFromJobs)
                            <i class="fa fa-exclamation-triangle adm-nav-warn" title="Blocked - a required document needs attention"></i>
                        @endif
                    </a>
                </li>
                <li class="{{ $admNav('driver-accepted-booking.*') }}">
                    <a href="{{ route('driver-accepted-booking.index') }}"><i class="fa fa-check-square" aria-hidden="true"></i><span>Accepted Booking</span></a>
                </li>
                @endif

                <li class="adm-nav-heading">Account</li>
                {{-- Documents stay available to drivers who registered but aren't active yet. --}}
                <li class="{{ $admNav('driver.docs.*') }}">
                    <a href="{{ route('driver.docs.index') }}"><i class="fa fa-file-alt" aria-hidden="true"></i><span>My Documents</span></a>
                </li>
                @if($admUser->status == 1)
                <li class="{{ $admNav('driveraccount') }}">
                    <a href="{{ route('driveraccount') }}"><i class="fa fa-user" aria-hidden="true"></i><span>My Account</span></a>
                </li>
                <li class="{{ $admNav('driverchangepass') }}">
                    <a href="{{ route('driverchangepass') }}"><i class="fa fa-lock" aria-hidden="true"></i><span>Change Password</span></a>
                </li>
                @endif
                @endif

                <li class="adm-nav-logout">
                    <a href="{{ route('logout') }}" onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                        <i class="fa fa-sign-out-alt" aria-hidden="true"></i><span>Logout</span>
                    </a>
                    <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
                        @csrf
                    </form>
                </li>
            </ul>
        </nav>

        <div id="content">
            {{-- ===== Shared top bar ===== --}}
            <header class="adm-topbar">
                <div class="adm-topbar-left">
                    <button type="button" id="admSidebarToggle" class="adm-icon-btn" aria-label="Toggle menu">
                        <i class="fas fa-bars"></i>
                    </button>
                    <div class="adm-heading">
                        <div class="adm-crumbs">
                            <a href="{{ $admHomeUrl }}">{{ $admType === 1 ? 'Admin' : 'Driver' }}</a>
                            @if($admSectionKey && $admSectionKey !== 'admin.home')
                                <span class="adm-crumb-sep">/</span>
                                @if($admAction && $admSectionUrl)
                                    <a href="{{ $admSectionUrl }}">{{ $admTitle }}</a>
                                @else
                                    <span>{{ $admTitle }}</span>
                                @endif
                            @endif
                            @if($admAction)
                                <span class="adm-crumb-sep">/</span>
                                <span>{{ $admAction }}</span>
                            @endif
                        </div>
                        <h1 class="adm-page-title">
                            @if($admAction && $admAction !== 'Details')
                                {{ $admAction === 'Add new' ? 'Add' : 'Edit' }} {{ $admTitle === 'Blog' ? 'Blog Post' : \Illuminate\Support\Str::singular($admTitle) }}
                            @else
                                {{ $admTitle }}@if($admAction === 'Details') <span class="adm-title-muted">· Details</span>@endif
                            @endif
                        </h1>
                    </div>
                </div>
                <div class="adm-topbar-right">
                    <div id="admTopActions" class="adm-top-actions"></div>
                    <a href="{{ url('/') }}" target="_blank" rel="noopener" class="adm-icon-btn adm-hide-sm" title="Open website">
                        <i class="fas fa-external-link-alt"></i>
                    </a>
                    <div class="adm-user">
                        <span class="adm-avatar">{{ $admInitials ?: 'U' }}</span>
                        <span class="adm-user-meta adm-hide-sm">
                            <strong>{{ $admUser->name }}</strong>
                            <small>{{ $admType === 1 ? 'Administrator' : 'Driver' }}</small>
                        </span>
                    </div>
                </div>
            </header>
            <div id="admFlash" class="adm-flash"></div>

            <style>
                li a i{
                    margin-right: 20px;
                }

                .list-unstyled i{
                    margin-right: 20px;
                }
                input[type='submit']{
                    text-transform: capitalize;
                }
                .rounded{
                    margin: 0 auto;
                }
            </style>
            <script>
                $('.alert').alert()
            </script>

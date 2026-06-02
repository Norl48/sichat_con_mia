<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Microsip') — SiChat Admin</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        body { background: #f4f6fa; }
        .sidebar {
            width: 240px;
            min-height: 100vh;
            background: #1a2236;
            color: #c8d3e8;
            position: fixed;
            top: 0; left: 0;
            padding-top: 1rem;
            z-index: 100;
        }
        .sidebar .brand {
            padding: 0.75rem 1.25rem 1.25rem;
            font-size: 1.1rem;
            font-weight: 700;
            color: #fff;
            border-bottom: 1px solid #2d3a54;
            margin-bottom: 0.5rem;
        }
        .sidebar .nav-section {
            padding: 0.5rem 1rem 0.25rem;
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #5c6f90;
        }
        .sidebar .nav-link {
            color: #c8d3e8;
            padding: 0.45rem 1.25rem;
            display: flex;
            align-items: center;
            gap: 0.6rem;
            font-size: 0.9rem;
            border-radius: 0;
            transition: background 0.15s;
        }
        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            background: #2d3a54;
            color: #fff;
        }
        .sidebar .nav-link i { width: 16px; text-align: center; }
        .main-content {
            margin-left: 240px;
            padding: 1.5rem 2rem;
        }
        .topbar {
            background: #fff;
            padding: 0.75rem 2rem;
            margin-left: 240px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .badge-PENDIENTE  { background: #ffc107; color: #000; }
        .badge-AUTORIZADO { background: #198754; }
        .badge-RECHAZADO  { background: #dc3545; }
        .badge-EXPIRADO   { background: #6c757d; }
        .badge-ERROR      { background: #dc3545; }
    </style>
    @stack('styles')
</head>
<body>

<nav class="sidebar">
    <div class="brand">
        <i class="fa fa-comments me-2"></i>SiChat
    </div>
    <div class="nav-section">Microsip</div>
    <a href="{{ route('microsip.authorizers.index') }}"
       class="nav-link {{ request()->routeIs('microsip.authorizers.*') ? 'active' : '' }}">
        <i class="fa fa-user-shield"></i> Usuarios autorizadores
    </a>
    <a href="{{ route('microsip.authorizations.index') }}"
       class="nav-link {{ request()->routeIs('microsip.authorizations.*') ? 'active' : '' }}">
        <i class="fa fa-clipboard-list"></i> Bitácora de autorizaciones
    </a>
    <div class="mt-auto" style="position:absolute; bottom:1rem; width:100%;">
        <form method="POST" action="{{ route('microsip.logout') }}">
            @csrf
            <button type="submit" class="nav-link btn btn-link w-100 text-start border-0">
                <i class="fa fa-sign-out-alt"></i> Cerrar sesión
            </button>
        </form>
    </div>
</nav>

<div class="topbar">
    <span class="text-muted small">@yield('breadcrumb', 'Microsip Admin')</span>
    <span class="small text-muted">
        <i class="fa fa-user me-1"></i>{{ auth()->user()?->name ?? 'Admin' }}
    </span>
</div>

<div class="main-content">
    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @yield('content')
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
@stack('scripts')
</body>
</html>

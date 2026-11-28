<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'Document Storage')</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-light">

    <nav class="navbar navbar-expand navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand" href="{{ route('documents.create') }}">
                Document Storage
            </a>

            <div class="navbar-nav ms-auto">
                <a
                    class="nav-link {{ request()->routeIs('documents.create') ? 'active' : '' }}"
                    href="{{ route('documents.create') }}"
                >
                    Upload
                </a>

                <a
                    class="nav-link {{ request()->routeIs('documents.index') ? 'active' : '' }}"
                    href="{{ route('documents.index') }}"
                >
                    Manage Documents
                </a>
            </div>
        </div>
    </nav>

    <main class="container py-5">
        @yield('content')
    </main>

</body>
</html>
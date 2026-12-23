<!DOCTYPE html>
<html lang="en">
<head>
    @include('layouts.head')
    <title>@yield('title') | {{ config('shopbridge.name') }}</title>
</head>
<body>
<main class="d-flex w-100 reveal-cards">
    <div class="container d-flex flex-column">
        <div class="row gx-0 vh-100">
            <div class="col-sm-10 col-md-8 col-lg-6 col-xl-5 mx-auto d-table h-100">
                <div class="d-table-cell align-middle">
                    <div class="text-center mt-4 mb-3">
                        <div class="h2 mb-1"><x-brand /></div>
                        <h1 class="h4">@yield('title')</h1>
                        @hasSection('lead')<p class="lead">@yield('lead')</p>@endif
                    </div>
                    <div class="card"><div class="card-body"><div class="m-sm-3">
                        <x-alerts />
                        @yield('content')
                    </div></div></div>
                    @yield('below')
                </div>
            </div>
        </div>
    </div>
</main>
</body>
</html>

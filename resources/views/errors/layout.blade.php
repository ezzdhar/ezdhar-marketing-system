{{-- Shared error page. Kept independent of the database and the session, so it renders even when they are down. --}}
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#27a853">
    <title>@yield('title') · ازدهار</title>
    <link rel="icon" href="{{ asset('favicon.png') }}" type="image/png">
    @vite(['resources/css/app.css'])
</head>
<body class="grid min-h-dvh place-items-center bg-cream p-6">
    <main class="card w-full max-w-md p-8 text-center sm:p-10">
        <img src="{{ asset('images/logo.png') }}" alt="ازدهار" class="mx-auto mb-6 h-12 w-auto">
        <p class="mb-2 text-5xl font-bold text-brand">@yield('code')</p>
        <h1 class="mb-2 text-xl font-bold text-ink">@yield('title')</h1>
        <p class="mb-8 text-sm leading-relaxed text-ink-soft">@yield('message')</p>
        <div class="flex flex-wrap justify-center gap-3">
            @section('actions')
                <a href="{{ url('/') }}" class="inline-flex h-11 items-center justify-center rounded-lg bg-brand px-5 text-sm font-semibold text-white hover:bg-brand-hover">الصفحة الرئيسية</a>
                <button type="button" onclick="history.back()" class="inline-flex h-11 items-center justify-center rounded-lg border border-ink-muted bg-white px-5 text-sm font-semibold text-ink-dark-active hover:bg-ink-light">رجوع</button>
            @show
        </div>
    </main>
</body>
</html>

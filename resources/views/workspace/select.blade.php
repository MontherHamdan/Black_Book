<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="utf-8" />
    <title>اختر لوحة التحكم | Black Book</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge" />
    <link rel="shortcut icon" href="{{ asset('assets/images/favicon.ico') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">

    <link href="{{ asset('assets/css/app.min.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('assets/css/icons.min.css') }}" rel="stylesheet" type="text/css" />

    <style>
        :root {
            --portal-bg: #f4f7fb;
            --portal-surface: #ffffff;
            --portal-text: #0f172a;
            --portal-muted: #64748b;
            --portal-border: #e2e8f0;
            --notebooks-accent: #4f46e5;
            --notebooks-soft: rgba(79, 70, 229, 0.1);
            --inventory-accent: #0d9488;
            --inventory-soft: rgba(13, 148, 136, 0.1);
        }

        body {
            font-family: 'Cairo', system-ui, -apple-system, sans-serif;
            background:
                radial-gradient(circle at 15% 15%, rgba(79, 70, 229, 0.08), transparent 40%),
                radial-gradient(circle at 85% 80%, rgba(13, 148, 136, 0.08), transparent 42%),
                var(--portal-bg);
            color: var(--portal-text);
            min-height: 100vh;
            margin: 0;
            display: flex;
            flex-direction: column;
        }

        .portal-header {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid var(--portal-border);
            padding: 14px 0;
        }

        .portal-user-pill {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            background: #f8fafc;
            border: 1px solid var(--portal-border);
            border-radius: 999px;
            padding: 6px 14px 6px 8px;
            font-size: 0.9rem;
            font-weight: 600;
        }

        .portal-avatar {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: linear-gradient(135deg, #4f46e5, #0d9488);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 0.85rem;
            object-fit: cover;
        }

        .portal-main {
            flex: 1;
            display: flex;
            align-items: center;
            padding: 48px 0 64px;
        }

        .portal-welcome-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 16px;
            border-radius: 999px;
            background: #ffffff;
            border: 1px solid var(--portal-border);
            color: var(--portal-muted);
            font-size: 0.9rem;
            font-weight: 600;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
        }

        .workspace-card {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            height: 100%;
            background: var(--portal-surface);
            border: 1px solid var(--portal-border);
            border-radius: 22px;
            padding: 32px 28px;
            text-decoration: none;
            color: inherit;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.06);
            transition: transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease;
            position: relative;
            overflow: hidden;
        }

        .workspace-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 20px 45px rgba(15, 23, 42, 0.11);
            color: inherit;
        }

        .workspace-card--notebooks:hover {
            border-color: rgba(79, 70, 229, 0.45);
        }

        .workspace-card--inventory:hover {
            border-color: rgba(13, 148, 136, 0.45);
        }

        .workspace-icon {
            width: 68px;
            height: 68px;
            border-radius: 18px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
            margin-bottom: 22px;
        }

        .workspace-card--notebooks .workspace-icon {
            background: var(--notebooks-soft);
            color: var(--notebooks-accent);
        }

        .workspace-card--inventory .workspace-icon {
            background: var(--inventory-soft);
            color: var(--inventory-accent);
        }

        .workspace-badge {
            font-size: 0.78rem;
            font-weight: 700;
            padding: 5px 12px;
            border-radius: 999px;
        }

        .workspace-card--notebooks .workspace-badge {
            background: var(--notebooks-soft);
            color: var(--notebooks-accent);
        }

        .workspace-card--inventory .workspace-badge {
            background: var(--inventory-soft);
            color: var(--inventory-accent);
        }

        .workspace-title {
            font-size: 1.45rem;
            font-weight: 800;
            margin-bottom: 10px;
            color: var(--portal-text);
        }

        .workspace-desc {
            color: var(--portal-muted);
            font-size: 0.98rem;
            line-height: 1.75;
            margin-bottom: 28px;
        }

        .workspace-cta {
            display: inline-flex;
            align-items: center;
            justify-content: space-between;
            width: 100%;
            padding: 12px 18px;
            border-radius: 14px;
            font-weight: 700;
            font-size: 0.98rem;
            transition: background-color 0.2s ease, color 0.2s ease;
        }

        .workspace-card--notebooks .workspace-cta {
            background: var(--notebooks-soft);
            color: var(--notebooks-accent);
        }

        .workspace-card--notebooks:hover .workspace-cta {
            background: var(--notebooks-accent);
            color: #ffffff;
        }

        .workspace-card--inventory .workspace-cta {
            background: var(--inventory-soft);
            color: var(--inventory-accent);
        }

        .workspace-card--inventory:hover .workspace-cta {
            background: var(--inventory-accent);
            color: #ffffff;
        }
    </style>
</head>

<body>
    @php
        $user = Auth::user();
        $initials = collect(explode(' ', $user->name))
            ->filter(fn ($part) => strlen($part) > 0)
            ->take(2)
            ->map(fn ($part) => strtoupper(substr($part, 0, 1)))
            ->implode('');
    @endphp

    <header class="portal-header">
        <div class="container d-flex align-items-center justify-content-between gap-3 flex-wrap">
            <div class="d-flex align-items-center gap-3">
                <img src="{{ asset('assets/images/Asset 4@4x.png') }}" alt="Black Book" style="height: 36px; width: auto;">
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <div class="portal-user-pill">
                    @if ($user->image)
                        <img src="{{ asset('storage/' . $user->image) }}" alt="{{ $user->name }}" class="portal-avatar">
                    @else
                        <span class="portal-avatar">{{ $initials ?: 'A' }}</span>
                    @endif
                    <span>{{ $user->name }}</span>
                </div>

                <form action="{{ route('auth.logout') }}" method="POST" class="m-0">
                    @csrf
                    <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill px-3 py-2 fw-semibold">
                        <i class="fe-log-out me-1"></i>
                        تسجيل الخروج
                    </button>
                </form>
            </div>
        </div>
    </header>

    <main class="portal-main">
        <div class="container">
            <div class="text-center mb-5">
                <div class="portal-welcome-pill mb-3">
                    <i class="mdi mdi-shield-account-outline text-primary"></i>
                    <span>أهلاً بك، {{ $user->name }}</span>
                </div>
                <h1 class="fw-bold mb-2" style="font-size: 2rem;">اختر لوحة التحكم</h1>
                <p class="text-muted mb-0" style="font-size: 1.05rem;">
                    حدّد القسم الذي ترغب في إدارته الآن
                </p>
            </div>

            <div class="row g-4 justify-content-center" style="max-width: 960px; margin: 0 auto;">
                <div class="col-md-6">
                    <a href="{{ route('admin.dashboard') }}" class="workspace-card workspace-card--notebooks">
                        <div>
                            <div class="d-flex align-items-start justify-content-between mb-2">
                                <div class="workspace-icon">
                                    <i class="mdi mdi-book-open-page-variant-outline"></i>
                                </div>
                                <span class="workspace-badge">قسم الدفاتر</span>
                            </div>
                            <h2 class="workspace-title">لوحة التحكم الخاصة بالدفاتر</h2>
                            <p class="workspace-desc">
                                إدارة طلبات دفاتر التخرج، المصممين، الطباعة، التغليف، التوصيل وإعدادات المتجر الحالية.
                            </p>
                        </div>

                        <div class="workspace-cta">
                            <span>الدخول إلى لوحة الدفاتر</span>
                            <i class="mdi mdi-arrow-left fs-5"></i>
                        </div>
                    </a>
                </div>

                <div class="col-md-6">
                    <a href="{{ route('inventory-sashes.dashboard') }}" class="workspace-card workspace-card--inventory">
                        <div>
                            <div class="d-flex align-items-start justify-content-between mb-2">
                                <div class="workspace-icon">
                                    <i class="mdi mdi-warehouse"></i>
                                </div>
                                <span class="workspace-badge">القسم الجديد</span>
                            </div>
                            <h2 class="workspace-title">المخزون والأوشحة</h2>
                            <p class="workspace-desc">
                                مساحة العمل المستقلة لإدارة المخزون، الأوشحة، أرواب التخرج، وخطوط الإنتاج القادمة.
                            </p>
                        </div>

                        <div class="workspace-cta">
                            <span>الدخول إلى المخزون والأوشحة</span>
                            <i class="mdi mdi-arrow-left fs-5"></i>
                        </div>
                    </a>
                </div>
            </div>
        </div>
    </main>

    <script src="{{ asset('assets/libs/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
</body>

</html>

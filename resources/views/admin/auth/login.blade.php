
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="robots" content="noindex, nofollow">

    <meta name="referrer" content="same-origin">

    <meta name="theme-color" content="#141414">

    <title>Administrator Login | VTB</title>

    <link rel="stylesheet"
          href="{{ asset('css/admin-login.css') }}">

</head>

<body>

    <main class="va-login">

        <!-- Brand Panel -->

        <section class="va-brand">

            <div class="va-brand-top">

                <a href="{{ route('home') }}"
                   class="va-logo">

                    VTB<span>.</span>

                </a>

                <span class="va-brand-label">
                    MANAGEMENT SUITE
                </span>

            </div>

            <div class="va-decoration"
                 aria-hidden="true">

                V

            </div>

            <div class="va-brand-content">

                <span class="va-eyebrow">

                    THE BUSINESS BEHIND THE BRAND

                </span>

                <h1>

                    Victory<br>
                    through<br>
                    <em>belief.</em>

                </h1>

                <p>

                    Every detail matters.
                    Manage your brand with confidence.

                </p>

            </div>

            <div class="va-brand-footer">

                <span>VTB — PRIVATE WORKSPACE</span>

                <span>{{ date('Y') }}</span>

            </div>

        </section>

        <!-- Login Panel -->

        <section class="va-access">

            <div class="va-access-top">

                <a href="{{ route('home') }}">

                    &larr; Back to storefront

                </a>

                <span>ADMINISTRATION</span>

            </div>

            <div class="va-form-container">

                <div class="va-access-label">

                    <span class="va-dot"></span>

                    AUTHORIZED PERSONNEL ONLY

                </div>

                <h2>Welcome back.</h2>

                <p class="va-description">

                    Sign in to your management workspace.

                </p>

                @if(session('success'))

                    <div class="va-alert va-alert-success"
                         role="status">

                        {{ session('success') }}

                    </div>

                @endif

                @if(session('warning'))

                    <div class="va-alert va-alert-warning"
                         role="alert">

                        {{ session('warning') }}

                    </div>

                @endif

                @if($errors->any())

                    <div class="va-alert va-alert-error"
                         role="alert">

                        {{ $errors->first() }}

                    </div>

                @endif

                <form method="POST"
                      action="{{ route('admin.login.store') }}"
                      id="va-login-form">

                    @csrf

                    <div class="va-field">

                        <label for="email">

                            Email address

                        </label>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            value="{{ old('email') }}"
                            placeholder="admin@example.com"
                            autocomplete="username"
                            maxlength="255"
                            required
                            autofocus
                        >

                    </div>

                    <div class="va-field">

                        <label for="password">

                            Password

                        </label>

                        <div class="va-password">

                            <input
                                type="password"
                                id="password"
                                name="password"
                                placeholder="Enter your password"
                                autocomplete="current-password"
                                maxlength="72"
                                required
                            >

                            <button
                                type="button"
                                id="va-password-toggle"
                                aria-label="Show password"
                                aria-pressed="false"
                            >

                                <svg
                                    width="20"
                                    height="20"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.5"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                >

                                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/>

                                    <circle cx="12"
                                            cy="12"
                                            r="3"/>

                                </svg>

                            </button>

                        </div>

                    </div>

                    <button
                        type="submit"
                        class="va-submit"
                        id="va-submit"
                    >

                        <span id="va-submit-text">

                            Access workspace

                        </span>

                        <span id="va-submit-arrow">

                            &rarr;

                        </span>

                    </button>

                </form>

                <div class="va-security">

                    <svg
                        width="17"
                        height="17"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.5"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >

                        <path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"/>

                        <path d="m9 12 2 2 4-4"/>

                    </svg>

                    Secure administrator access

                </div>

            </div>

            <footer class="va-access-footer">

                <span>

                    &copy; {{ date('Y') }} VTB.

                </span>

                <span>

                    Private management system

                </span>

            </footer>

        </section>

    </main>

    <script>

        const password = document.getElementById(
            'password'
        );

        const toggle = document.getElementById(
            'va-password-toggle'
        );

        const form = document.getElementById(
            'va-login-form'
        );

        const submit = document.getElementById(
            'va-submit'
        );

        const submitText = document.getElementById(
            'va-submit-text'
        );

        const submitArrow = document.getElementById(
            'va-submit-arrow'
        );

        toggle.addEventListener('click', () => {

            const visible = password.type === 'password';

            password.type = visible
                ? 'text'
                : 'password';

            toggle.setAttribute(
                'aria-pressed',
                String(visible)
            );

            toggle.setAttribute(
                'aria-label',
                visible
                    ? 'Hide password'
                    : 'Show password'
            );

        });

        form.addEventListener('submit', () => {

            submit.disabled = true;

            submitText.textContent = 'Authenticating...';

            submitArrow.classList.add('va-spinner');

            submitArrow.textContent = '';

        });

        window.addEventListener('pageshow', () => {

            submit.disabled = false;

            submitText.textContent = 'Access workspace';

            submitArrow.classList.remove('va-spinner');

            submitArrow.textContent = '→';

        });

    </script>

</body>

</html>

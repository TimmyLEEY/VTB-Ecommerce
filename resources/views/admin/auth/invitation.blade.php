
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <meta name="robots" content="noindex,nofollow">

    <meta name="referrer" content="no-referrer">

    <title>Accept Invitation | VTB</title>

    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">

</head>

<body class="va-invitation-page">

    <main class="va-invitation-layout">

        <section class="va-invitation-brand">

            <div class="va-invitation-logo">VTB.</div>

            <span>VICTORY THROUGH BELIEF</span>

            <div>

                <h1>Great things are built together.</h1>

                <p>
                    Welcome to the private VTB management workspace.
                </p>

            </div>

            <small>PRIVATE WORKSPACE · AUTHORIZED PERSONNEL ONLY</small>

        </section>

        <section class="va-invitation-content">

            <div class="va-invitation-form">

                <span class="va-eyebrow">YOUR INVITATION</span>

                <h1>Join the team.</h1>

                <p>
                    Welcome, {{ $invitation->name }}.
                    Create your password to activate your account.
                </p>

                @if($errors->any())

                    <div class="va-invitation-errors">

                        @foreach($errors->all() as $error)
                            <p>{{ $error }}</p>
                        @endforeach

                    </div>

                @endif

                <form method="POST"
                      action="{{ route('admin.invitation.store') }}">

                    @csrf

                    <div class="va-form-field">

                        <label for="invited_email">Email address</label>

                        <input type="email"
                               id="invited_email"
                               value="{{ $invitation->email }}"
                               readonly>

                    </div>

                    <div class="va-form-field">

                        <label for="password">Create password</label>

                        <input type="password"
                               name="password"
                               id="password"
                               autocomplete="new-password"
                               minlength="12"
                               maxlength="72"
                               required>

                    </div>

                    <div class="va-form-field">

                        <label for="password_confirmation">
                            Confirm password
                        </label>

                        <input type="password"
                               name="password_confirmation"
                               id="password_confirmation"
                               autocomplete="new-password"
                               minlength="12"
                               maxlength="72"
                               required>

                    </div>

                    <p class="va-muted">
                        Your password must contain at least 12 characters.
                    </p>

                    <button type="submit" class="va-team-button">
                        Activate my account
                    </button>

                </form>

            </div>

        </section>

    </main>

</body>

</html>

@extends('emails.layout')

@section('title', 'Reset your password — VTB')

@section('preheader',
    'Securely reset your VTB account password.'
)

@section('eyebrow', 'A SECURE NEW BEGINNING')

@section('heading', 'Make it yours again.')

@section('content')

    <p style="font-size:17px;
              font-weight:600;
              color:#101010;
              margin:0 0 20px;">

        Hello, {{ $name }}.

    </p>

    <p style="margin:0 0 18px;">

        We received a request to reset the password
        associated with your VTB account.

    </p>

    <p style="margin:0 0 30px;">

        Your personal space should always belong to you.
        Use the secure button below to create a new password
        and regain access to your account.

    </p>


    <!-- RESET PASSWORD BUTTON -->

    <table role="presentation"
           width="100%"
           cellpadding="0"
           cellspacing="0">

        <tr>

            <td align="center"
                bgcolor="#101010">

                <a href="{{ $resetUrl }}"
                   class="email-button"
                   style="display:block;
                          padding:19px 25px;
                          font-family:Arial,
                          Helvetica,
                          sans-serif;
                          font-size:12px;
                          font-weight:600;
                          letter-spacing:1.5px;
                          color:#ffffff;
                          text-decoration:none;">

                    RESET MY PASSWORD &nbsp; &rarr;

                </a>

            </td>

        </tr>

    </table>


    <!-- SECURITY NOTICE -->

    <table role="presentation"
           width="100%"
           cellpadding="0"
           cellspacing="0"
           style="margin-top:25px;">

        <tr>

            <td bgcolor="#f3efe7"
                style="padding:18px 20px;
                       border-left:3px solid #b49a72;
                       color:#655c50;
                       font-size:12px;
                       line-height:1.8;">

                <strong>Your security matters.</strong>

                <br>

                This password reset link expires in
                {{ $expiresIn }} minutes.

                Never share this link with anyone.

            </td>

        </tr>

    </table>


    <!-- FALLBACK LINK -->

    <p style="font-size:12px;
              color:#74736f;
              margin:28px 0 10px;">

        If the button above does not work, copy and paste
        the following link into your browser:

    </p>

    <p style="font-size:11px;
              line-height:1.8;
              word-break:break-all;
              overflow-wrap:anywhere;
              margin:0 0 28px;">

        <a href="{{ $resetUrl }}"
           style="color:#806b4d;
                  text-decoration:underline;">

            {{ $resetUrl }}

        </a>

    </p>


    <!-- SECURITY FOOTNOTE -->

    <div style="border-top:1px solid #e5e1da;
                padding-top:20px;">

        <p style="font-size:12px;
                  color:#74736f;
                  line-height:1.8;
                  margin:0 0 18px;">

            If you did not request a password reset,
            no action is required. Your current password
            will remain unchanged.

        </p>

        <p style="font-size:12px;
                  color:#74736f;
                  line-height:1.8;
                  margin:0 0 18px;">

            VTB will never ask you to share your password
            or password reset link.

        </p>

        <p style="font-size:13px;
                  color:#101010;
                  margin:0;">

            With belief,

            <br>

            <strong>The VTB Team.</strong>

        </p>

    </div>

@endsection
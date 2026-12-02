@extends('emails.layout')

@section('title', 'Verify your email — VTB')

@section('preheader',
    'Welcome to VTB. Confirm your email to activate your member space.'
)

@section('eyebrow', 'YOUR JOURNEY BEGINS HERE')

@section('heading', 'Belief begins with you.')

@section('content')

    <p style="font-size:17px;
              font-weight:600;
              color:#101010;
              margin:0 0 20px;">

        Hello, {{ $name }}.

    </p>

    <p style="margin:0 0 18px;">

        Welcome to <strong>Victory Through Belief.</strong>

    </p>

    <p style="margin:0 0 18px;">

        You are one step closer to becoming part of something
        greater. A community built around individuality,
        confidence and the belief in who you are.

    </p>

    <p style="margin:0 0 30px;">

        Confirm your email address below to activate your
        personal VTB member space.

    </p>


    <!-- VERIFICATION BUTTON -->

    <table role="presentation"
           width="100%"
           cellpadding="0"
           cellspacing="0">

        <tr>

            <td align="center"
                bgcolor="#101010">

                <a href="{{ $verificationUrl }}"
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

                    VERIFY MY EMAIL &nbsp; &rarr;

                </a>

            </td>

        </tr>

    </table>


    <!-- EXPIRATION NOTICE -->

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

                <strong>For your security</strong>

                <br>

                This verification link expires in
                {{ $expiresIn }} minutes.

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

        <a href="{{ $verificationUrl }}"
           style="color:#806b4d;
                  text-decoration:underline;">

            {{ $verificationUrl }}

        </a>

    </p>


    <!-- SECURITY FOOTNOTE -->

    <div style="border-top:1px solid #e5e1da;
                padding-top:20px;">

        <p style="font-size:12px;
                  color:#74736f;
                  line-height:1.8;
                  margin:0 0 18px;">

            If you did not create a VTB account,
            you can safely ignore this email.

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
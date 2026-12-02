@extends('emails.layout')

@section('title', 'Create your password — VTB')

@section('preheader',
    'Confirm your request to create a VTB account password.'
)

@section('eyebrow', 'YOUR IDENTITY. YOUR CONTROL.')

@section('heading', 'Make it yours.')

@section('content')

    <p style="font-size:17px;
              font-weight:600;
              color:#101010;
              margin:0 0 20px;">

        Hello, {{ $name }}.

    </p>

    <p style="margin:0 0 18px;">

        We received a request to create a password
        for your VTB account.

    </p>

    <p style="margin:0 0 18px;">

        Once your password has been created,
        you will be able to sign in using either
        your Google account or your email address
        and password.

    </p>

    <p style="margin:0 0 30px;">

        Confirm your request using the secure
        button below.

    </p>

    <table role="presentation"
           width="100%"
           cellpadding="0"
           cellspacing="0">

        <tr>

            <td align="center"
                bgcolor="#101010">

                <a href="{{ $creationUrl }}"
                   class="email-button"
                   style="display:block;
                          padding:19px 25px;
                          font-size:12px;
                          font-weight:600;
                          letter-spacing:1.5px;
                          color:#ffffff;
                          text-decoration:none;">

                    CREATE MY PASSWORD &nbsp; &rarr;

                </a>

            </td>

        </tr>

    </table>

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

                This link expires in {{ $expiresIn }}
                minutes and can only be used once.

                <br><br>

                Open this link in the same browser
                where you requested password creation.

                Never share this link with anyone.

            </td>

        </tr>

    </table>

    <p style="font-size:12px;
              color:#74736f;
              margin:28px 0 10px;">

        If the button does not work, copy and paste
        the following link into your browser:

    </p>

    <p style="font-size:11px;
              word-break:break-all;
              overflow-wrap:anywhere;
              line-height:1.8;
              margin:0 0 28px;">

        <a href="{{ $creationUrl }}"
           style="color:#806b4d;
                  text-decoration:underline;">

            {{ $creationUrl }}

        </a>

    </p>

    <div style="border-top:1px solid #e5e1da;
                padding-top:20px;">

        <p style="font-size:12px;
                  color:#74736f;
                  line-height:1.8;">

            If you did not request this change,
            do not use the link. Review your account
            security and sign out of unfamiliar devices.

        </p>

        <p style="font-size:13px;
                  color:#101010;">

            With belief,

            <br>

            <strong>The VTB Team.</strong>

        </p>

    </div>

@endsection
@extends('emails.layout')

@section('title', 'Account Security Alert — VTB')

@section('preheader', 'A security update has been recorded on your VTB account.')

@section('eyebrow', 'YOUR SECURITY. OUR PRIORITY.')

@section('heading', 'Protected by belief.')

@section('content')

    <p style="font-size:17px;
              font-weight:600;
              color:#101010;
              margin:0 0 20px;">

        Hello, {{ $name }}.

    </p>

    <p style="margin:0 0 20px;">

        We are writing to inform you about a recent
        security activity on your VTB account.

    </p>

    <table role="presentation"
           width="100%"
           cellpadding="0"
           cellspacing="0"
           style="margin:25px 0;">

        <tr>

            <td bgcolor="#f3efe7"
                style="padding:24px;
                       border-left:3px solid #b49a72;">

                <p style="font-size:10px;
                          letter-spacing:2px;
                          color:#92774f;
                          margin:0 0 12px;">

                    SECURITY ACTIVITY

                </p>

                <h2 style="font-family:Georgia,serif;
                           font-size:25px;
                           font-weight:400;
                           color:#101010;
                           margin:0 0 12px;">

                    {{ $activityTitle }}

                </h2>

                <p style="font-size:13px;
                          color:#655c50;
                          line-height:1.8;
                          margin:0;">

                    {{ $activityDescription }}

                </p>

            </td>

        </tr>

    </table>


    <table role="presentation"
           width="100%"
           cellpadding="0"
           cellspacing="0"
           style="font-size:13px;
                  margin:25px 0;">

        <tr>

            <td style="padding:14px 0;
                       border-bottom:1px solid #e5e1da;
                       color:#74736f;">

                Date and time

            </td>

            <td align="right"
                style="padding:14px 0;
                       border-bottom:1px solid #e5e1da;
                       color:#101010;">

                {{ $occurredAt }}

            </td>

        </tr>

        <tr>

            <td style="padding:14px 0;
                       border-bottom:1px solid #e5e1da;
                       color:#74736f;">

                Requesting device

            </td>

            <td align="right"
                style="padding:14px 0;
                       border-bottom:1px solid #e5e1da;
                       color:#101010;">

                {{ $device }}

            </td>

        </tr>

        <tr>

            <td style="padding:14px 0;
                       border-bottom:1px solid #e5e1da;
                       color:#74736f;">

                IP address

            </td>

            <td align="right"
                style="padding:14px 0;
                       border-bottom:1px solid #e5e1da;
                       color:#101010;">

                {{ $ipAddress }}

            </td>

        </tr>

    </table>


    <p style="font-size:13px;
              line-height:1.8;
              margin:25px 0;">

        If you performed this action, no further
        action is required.

    </p>


    <table role="presentation"
           width="100%"
           cellpadding="0"
           cellspacing="0">

        <tr>

            <td bgcolor="#faf0ed"
                style="padding:20px;
                       border-left:3px solid #a13c36;">

                <strong style="font-size:13px;
                               color:#a13c36;">

                    Don't recognise this activity?

                </strong>

                <p style="font-size:12px;
                          line-height:1.8;
                          color:#765650;
                          margin:10px 0 0;">

                    Review your account security immediately.
                    Change or reset your password and sign out
                    unfamiliar devices.

                    If you use Google to sign in, review the
                    security of your Google account as well.

                </p>

            </td>

        </tr>

    </table>


    <table role="presentation"
           width="100%"
           cellpadding="0"
           cellspacing="0"
           style="margin:30px 0;">

        <tr>

            <td bgcolor="#101010"
                align="center">

                <a href="{{ $securityUrl }}"
                   style="display:block;
                          padding:19px 25px;
                          font-size:12px;
                          font-weight:600;
                          letter-spacing:1.5px;
                          color:#ffffff;
                          text-decoration:none;">

                    REVIEW ACCOUNT SECURITY &nbsp; &rarr;

                </a>

            </td>

        </tr>

    </table>


    <p style="font-size:12px;
              color:#74736f;
              line-height:1.8;">

        For your protection, VTB will never ask you
        to share your password or verification codes
        through email.

    </p>

    <p style="font-size:13px;
              color:#101010;
              margin-top:25px;">

        With belief,

        <br>

        <strong>The VTB Team.</strong>

    </p>

@endsection
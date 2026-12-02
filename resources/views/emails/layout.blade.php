<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="color-scheme" content="light">

    <meta name="supported-color-schemes" content="light">

    <title>@yield('title', 'VTB')</title>

    <style>

        body {
            margin: 0;
            padding: 0;
            width: 100%;
            background-color: #eeece7;
            font-family: Arial, Helvetica, sans-serif;
            -webkit-text-size-adjust: 100%;
        }

        table {
            border-collapse: collapse;
            border-spacing: 0;
        }

        img {
            border: 0;
            outline: none;
            display: block;
        }

        a {
            text-decoration: none;
        }

        @media only screen and (max-width: 600px) {

            .email-wrapper {
                padding: 12px 8px !important;
            }

            .email-container {
                width: 100% !important;
            }

            .email-content {
                padding: 30px 23px !important;
            }

            .email-hero {
                padding: 35px 20px !important;
            }

            .email-heading {
                font-size: 34px !important;
            }

            .email-button {
                display: block !important;
                text-align: center !important;
            }

        }

    </style>

</head>

<body style="margin:0;
             padding:0;
             background-color:#eeece7;">

    <!-- EMAIL PREVIEW TEXT -->

    <div style="display:none;
                max-height:0;
                overflow:hidden;
                opacity:0;
                font-size:1px;
                color:#eeece7;">

        @yield('preheader', 'Your personal VTB experience.')

    </div>


    <!-- OUTER WRAPPER -->

    <table role="presentation"
           width="100%"
           cellpadding="0"
           cellspacing="0"
           bgcolor="#eeece7">

        <tr>

            <td align="center"
                class="email-wrapper"
                style="padding:40px 15px;">


                <!-- EMAIL CONTAINER -->

                <table role="presentation"
                       width="600"
                       cellpadding="0"
                       cellspacing="0"
                       class="email-container"
                       style="width:100%;
                              max-width:600px;
                              background-color:#ffffff;">


                    <!-- BRAND HEADER -->

                    <tr>

                        <td align="center"
                            bgcolor="#101010"
                            style="padding:38px 20px;">

                            <div style="font-family:Georgia,
                                        'Times New Roman',
                                        serif;
                                        font-size:39px;
                                        letter-spacing:13px;
                                        font-weight:400;
                                        color:#ffffff;
                                        padding-left:13px;">

                                VTB

                            </div>

                            <div style="font-size:8px;
                                        letter-spacing:3px;
                                        line-height:2;
                                        color:#b49a72;
                                        margin-top:12px;">

                                VICTORY THROUGH BELIEF

                            </div>

                        </td>

                    </tr>


                    <!-- GOLD ACCENT -->

                    <tr>

                        <td bgcolor="#b49a72"
                            height="3"
                            style="height:3px;
                                   font-size:0;
                                   line-height:0;">

                            &nbsp;

                        </td>

                    </tr>


                    <!-- EDITORIAL HERO -->

                    <tr>

                        <td align="center"
                            bgcolor="#eee8dd"
                            class="email-hero"
                            style="padding:45px 35px;">

                            <div style="font-family:Georgia,
                                        serif;
                                        font-size:45px;
                                        font-style:italic;
                                        color:#a48a65;
                                        margin-bottom:18px;">

                                V.

                            </div>

                            <div style="font-size:9px;
                                        letter-spacing:2.5px;
                                        color:#806b4d;
                                        line-height:1.8;
                                        margin-bottom:15px;">

                                @yield('eyebrow', 'THE VTB COMMUNITY')

                            </div>

                            <h1 class="email-heading"
                                style="font-family:Georgia,
                                       'Times New Roman',
                                       serif;
                                       font-size:43px;
                                       font-weight:400;
                                       line-height:1.15;
                                       letter-spacing:-1.5px;
                                       color:#101010;
                                       margin:0;">

                                @yield('heading')

                            </h1>

                        </td>

                    </tr>


                    <!-- MAIN EMAIL CONTENT -->

                    <tr>

                        <td class="email-content"
                            style="padding:45px 42px;
                                   font-family:Arial,
                                   Helvetica,
                                   sans-serif;
                                   color:#444444;
                                   font-size:14px;
                                   line-height:1.9;">

                            @yield('content')

                        </td>

                    </tr>


                    <!-- BRAND SIGNATURE -->

                    <tr>

                        <td align="center"
                            style="padding:0 30px 38px;">

                            <div style="width:45px;
                                        height:1px;
                                        background-color:#b49a72;
                                        margin:0 auto 25px;">

                            </div>

                            <div style="font-family:Georgia,
                                        serif;
                                        font-size:42px;
                                        font-style:italic;
                                        color:#a48a65;">

                                V.

                            </div>

                            <p style="font-size:9px;
                                      letter-spacing:2px;
                                      line-height:1.8;
                                      color:#806b4d;
                                      margin:12px 0 0;">

                                BELIEVE IN WHO YOU ARE.

                            </p>

                        </td>

                    </tr>


                    <!-- FOOTER -->

                    <tr>

                        <td align="center"
                            bgcolor="#101010"
                            style="padding:32px 25px;">

                            <p style="font-family:Georgia,
                                      serif;
                                      font-size:19px;
                                      color:#ffffff;
                                      margin:0 0 12px;">

                                Victory Through Belief.

                            </p>

                            <p style="font-size:11px;
                                      line-height:1.8;
                                      color:#b5b5b5;
                                      margin:0 0 20px;">

                                More than clothing.
                                A belief in who you are.

                            </p>

                            <div style="height:1px;
                                        background-color:#333333;
                                        margin-bottom:20px;">

                            </div>

                            <p style="font-size:10px;
                                      color:#a5a5a5;
                                      line-height:1.8;
                                      margin:0;">

                                &copy; {{ date('Y') }} VTB.
                                All rights reserved.

                            </p>

                            <p style="font-size:10px;
                                      color:#a5a5a5;
                                      line-height:1.8;
                                      margin:10px 0 0;">

                                This is an automated transactional email
                                relating to your VTB account.

                            </p>

                        </td>

                    </tr>

                </table>

            </td>

        </tr>

    </table>

</body>

</html>
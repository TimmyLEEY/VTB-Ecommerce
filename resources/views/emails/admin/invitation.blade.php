
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>VTB Administrator Invitation</title>
</head>

<body style="margin:0;background:#f6f5f2;font-family:Arial,sans-serif;color:#141414;">

    <table width="100%" cellpadding="0" cellspacing="0"
           style="padding:35px 15px;">

        <tr>
            <td align="center">

                <table width="100%" cellpadding="0" cellspacing="0"
                       style="max-width:580px;background:#ffffff;">

                    <tr>
                        <td style="background:#141414;color:#ffffff;padding:35px;">

                            <div style="font-family:Georgia,serif;font-size:40px;">
                                VTB.
                            </div>

                            <p style="font-size:10px;letter-spacing:3px;">
                                VICTORY THROUGH BELIEF
                            </p>

                        </td>
                    </tr>

                    <tr>

                        <td style="padding:35px;">

                            <p style="font-size:10px;letter-spacing:2px;color:#777;">
                                PRIVATE WORKSPACE
                            </p>

                            <h1 style="font-family:Georgia,serif;font-weight:normal;font-size:32px;">
                                You're invited.
                            </h1>

                            <p>Hello {{ $invitation->name }},</p>

                            <p style="line-height:1.8;color:#555;">
                                You have been invited to join the VTB
                                management workspace as
                                {{ ucfirst($invitation->admin_role) }}.
                            </p>

                            <p style="line-height:1.8;color:#555;">
                                Accept your invitation and create a secure
                                password to activate your account.
                            </p>

                            <a href="{{ $invitationUrl }}"
                               style="display:inline-block;background:#141414;color:#ffffff;padding:16px 25px;text-decoration:none;margin:20px 0;">
                                Accept invitation
                            </a>

                            <p style="font-size:12px;color:#777;line-height:1.8;">
                                This invitation expires on
                                {{ $invitation->expires_at->copy()->utc()->format('d M Y, H:i') }}
                                UTC and can only be used once.
                                Do not forward this email.
                            </p>

                            <p style="font-size:12px;color:#777;line-height:1.8;">
                                If you were not expecting this invitation,
                                you can safely ignore this email.
                            </p>

                        </td>

                    </tr>

                    <tr>
                        <td style="padding:25px 35px;border-top:1px solid #eee;font-size:11px;color:#777;">
                            VTB — Private Administrator Workspace
                        </td>
                    </tr>

                </table>

            </td>
        </tr>

    </table>

</body>
</html>

<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<title>{{ config('app.name', 'Cognita') }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="x-apple-disable-message-reformatting" />
<meta name="format-detection" content="telephone=no,address=no,email=no,date=no,url=no" />
<meta name="color-scheme" content="light dark" />
<meta name="supported-color-schemes" content="light dark" />
<style>
@media only screen and (max-width: 620px) {
    .email-wrapper {
        padding: 18px 10px !important;
    }

    .content,
    .inner-body,
    .footer {
        width: 100% !important;
    }

    .content-cell {
        padding: 28px 22px 30px !important;
    }

    .header {
        padding: 0 2px 16px !important;
    }

    .action,
    .action-cell,
    .button-wrap {
        width: 100% !important;
    }

    .button-cell {
        display: block !important;
        width: 100% !important;
        padding-left: 18px !important;
        padding-right: 18px !important;
        text-align: center !important;
    }

    .button {
        display: block !important;
        text-align: center !important;
    }
}

@media (prefers-color-scheme: dark) {
    body,
    .wrapper {
        background-color: #0a0f14 !important;
    }

    .inner-body {
        background-color: #101820 !important;
        border-color: #202b36 !important;
    }

    .brand-stripe {
        background-color: #34d399 !important;
    }

    .brand-mark {
        background-color: #34d399 !important;
    }

    .brand-mark-link {
        color: #04140d !important;
    }

    .brand-name,
    h1,
    h2,
    h3,
    strong {
        color: #edf2f6 !important;
    }

    a {
        color: #6ee7b7 !important;
    }

    .brand-tagline,
    .footer-copy,
    .footer-note {
        color: #7e8a99 !important;
    }

    p,
    .content-cell,
    .content-cell p,
    .content-cell li,
    .content-cell td,
    .table td {
        color: #a5b0bd !important;
    }

    .subcopy-box,
    .panel-content {
        background-color: #0c1219 !important;
        border-color: #202b36 !important;
    }

    .subcopy-box p,
    .subcopy-box a,
    .subcopy-box span {
        color: #7e8a99 !important;
    }

    .button-cell,
    .button-primary,
    .button-blue {
        background-color: #34d399 !important;
    }

    .button-cell.button-success,
    .button-cell.button-green {
        background-color: #3ecf95 !important;
    }

    .button-cell.button-error,
    .button-cell.button-red {
        background-color: #f97066 !important;
    }

    .button-cell a,
    .button {
        color: #04140d !important;
    }
}
</style>
{!! $head ?? '' !!}
</head>
<body class="email-body">
<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="email-wrapper" align="center">
<table class="content" width="100%" cellpadding="0" cellspacing="0" role="presentation">
{!! $header ?? '' !!}

<!-- Email Body -->
<tr>
<td class="body" width="100%" cellpadding="0" cellspacing="0" style="border: hidden !important;">
<table class="inner-body" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="brand-stripe" height="4" style="height: 4px; font-size: 0; line-height: 4px;">&nbsp;</td>
</tr>
<!-- Body content -->
<tr>
<td class="content-cell">
{!! Illuminate\Mail\Markdown::parse($slot) !!}

{!! $subcopy ?? '' !!}
</td>
</tr>
</table>
</td>
</tr>

{!! $footer ?? '' !!}
</table>
</td>
</tr>
</table>
</body>
</html>

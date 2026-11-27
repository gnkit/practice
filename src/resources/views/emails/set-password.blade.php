<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('mail.set_password.title') }}</title>
</head>
<body style="font-family: sans-serif; line-height: 1.5; color: #111827;">
    <p>{{ __('mail.set_password.intro', ['name' => $user->full_name !== '' ? ', '.$user->full_name : '']) }}</p>

    <p>
        <a href="{{ $url }}" style="display: inline-block; padding: 10px 16px; background: #111827; color: #ffffff; text-decoration: none; border-radius: 6px;">
            {{ __('mail.set_password.action') }}
        </a>
    </p>

    <p style="color: #6b7280; font-size: 13px;">
        {{ __('mail.set_password.footer', ['date' => $expiresAt->format('d.m.Y H:i')]) }}
    </p>
</body>
</html>

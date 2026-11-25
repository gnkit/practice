<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <title>Установка пароля</title>
</head>
<body style="font-family: sans-serif; line-height: 1.5; color: #111827;">
    <p>Здравствуйте{{ $user->full_name !== '' ? ', '.$user->full_name : '' }}.</p>

    <p>Для входа в систему практики задайте пароль по ссылке ниже.</p>

    <p>
        <a href="{{ $url }}" style="display: inline-block; padding: 10px 16px; background: #111827; color: #ffffff; text-decoration: none; border-radius: 6px;">
            Задать пароль
        </a>
    </p>

    <p style="color: #6b7280; font-size: 13px;">
        Ссылка действует до {{ $expiresAt->format('d.m.Y H:i') }} и работает один раз.
        Если вы не запрашивали доступ, просто игнорируйте письмо.
    </p>
</body>
</html>

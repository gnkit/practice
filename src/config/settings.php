<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Application settings
    |--------------------------------------------------------------------------
    |
    | Only settings that are actually read by the code are listed here.
    | Labels, types and validation live in code (the contract), values live in
    | the `settings` table and are edited by an administrator.
    |
    */

    'groups' => [
        'auth' => [
            'label' => 'Безопасность',
            'settings' => [
                'auth.password_min_length' => [
                    'label' => 'Минимальная длина пароля',
                    'hint' => 'От 8 до 64 символов.',
                    'type' => 'int',
                    'default' => 10,
                    'rules' => ['integer', 'min:8', 'max:64'],
                ],
                'auth.weak_password_check' => [
                    'label' => 'Проверять пароль по списку слабых',
                    'hint' => 'Отклонять qwerty1234, password123 и подобные.',
                    'type' => 'bool',
                    'default' => true,
                    'rules' => ['boolean'],
                ],
                'auth.activation_code_ttl_days' => [
                    'label' => 'Срок действия кода активации, дней',
                    'hint' => 'По умолчанию 14 дней.',
                    'type' => 'int',
                    'default' => 14,
                    'rules' => ['integer', 'min:1', 'max:90'],
                ],
            ],
        ],
        'ui' => [
            'label' => 'Интерфейс',
            'settings' => [
                'ui.per_page' => [
                    'label' => 'Элементов на странице',
                    'hint' => 'Сколько строк показывать в списках по умолчанию.',
                    'type' => 'int',
                    'default' => 20,
                    'rules' => ['integer', 'min:5', 'max:100'],
                ],
            ],
        ],
    ],
];

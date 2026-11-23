<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Permission catalog
    |--------------------------------------------------------------------------
    |
    | Every permission here is checked somewhere in the code. The catalog is
    | code-defined: an admin can assign these to roles, but cannot invent new
    | capabilities, because a permission without a check means nothing.
    |
    */

    'groups' => [
        'reference' => [
            'label' => 'Справочники',
            'permissions' => [
                'reference.view' => 'Просмотр справочников',
                'reference.manage' => 'Изменение справочников',
            ],
        ],
        'users' => [
            'label' => 'Пользователи',
            'permissions' => [
                'users.view' => 'Просмотр пользователей в своей области',
                'users.view_all' => 'Просмотр всех пользователей',
                'users.manage' => 'Создание, изменение, роли, блокировка',
                'users.import' => 'Импорт студентов и преподавателей',
            ],
        ],
        'roles' => [
            'label' => 'Роли и права',
            'permissions' => [
                'roles.view' => 'Просмотр ролей',
                'roles.manage' => 'Изменение ролей и прав',
            ],
        ],
        'settings' => [
            'label' => 'Настройки',
            'permissions' => [
                'settings.view' => 'Просмотр настроек',
                'settings.manage' => 'Изменение настроек',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | System roles
    |--------------------------------------------------------------------------
    |
    | Seeded once. They cannot be deleted or renamed, but an admin may change
    | their permission set in the matrix.
    |
    */

    'roles' => [
        'admin' => [
            'label' => 'Администратор',
            'permissions' => '*',
        ],
        'umo' => [
            'label' => 'Специалист УМО',
            'permissions' => [
                'reference.view',
                'reference.manage',
                'users.view',
                'users.view_all',
                'users.import',
                'roles.view',
            ],
        ],
        'dean' => [
            'label' => 'Декан',
            'permissions' => ['reference.view', 'users.view'],
        ],
        'department_head' => [
            'label' => 'Заведующий кафедрой',
            'permissions' => ['reference.view', 'users.view'],
        ],
        'ccibp' => [
            'label' => 'Специалист ЦКиБП',
            'permissions' => ['reference.view'],
        ],
        'teacher' => [
            'label' => 'Преподаватель',
            'permissions' => [],
        ],
        'student' => [
            'label' => 'Студент',
            'permissions' => [],
        ],
        'subject_teacher' => [
            'label' => 'Внешний преподаватель (предмет)',
            'permissions' => [],
        ],
        'class_teacher' => [
            'label' => 'Внешний преподаватель (группа)',
            'permissions' => [],
        ],
    ],
];

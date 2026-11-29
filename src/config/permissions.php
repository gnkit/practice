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
        'orders' => [
            'label' => 'Приказы и назначения',
            'permissions' => [
                'orders.view' => 'Просмотр приказов, организаций и назначений',
                'orders.view_all' => 'Просмотр всех приказов и назначений',
                'orders.manage' => 'Создание и изменение приказов и организаций',
                'assignments.manage' => 'Создание и изменение назначений',
            ],
        ],
        'diary' => [
            'label' => 'Дневники',
            'permissions' => [
                'diaries.view' => 'Просмотр дневников и недель',
                'diaries.view_all' => 'Просмотр всех дневников и недель',
                'diaries.manage' => 'Изменение дневников и периодов практики',
                'diaries.manage_past_submission' => 'Правка периода после первой сдачи',
                'diaries.regrade' => 'Переоценка после публикации итога',
            ],
        ],
        'reports' => [
            'label' => 'Отчёты',
            'permissions' => [
                'reports.view' => 'Просмотр отчётов',
                'reports.view_all' => 'Просмотр всех отчётов',
                'reports.export' => 'Экспорт отчётов в Excel',
            ],
        ],
        'roles' => [
            'label' => 'Роли и права',
            'permissions' => [
                'roles.view' => 'Просмотр ролей',
                'roles.manage' => 'Изменение ролей и прав',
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
                'orders.view',
                'orders.view_all',
                'orders.manage',
                'assignments.manage',
                'diaries.view',
                'diaries.view_all',
                'diaries.manage',
                'reports.view',
                'reports.view_all',
                'reports.export',
            ],
        ],
        'dean' => [
            'label' => 'Декан',
            'permissions' => [
                'reference.view',
                'users.view',
                'orders.view',
                'diaries.view',
                'reports.view',
                'reports.export',
            ],
        ],
        'department_head' => [
            'label' => 'Заведующий кафедрой',
            'permissions' => [
                'reference.view',
                'users.view',
                'orders.view',
                'diaries.view',
                'reports.view',
                'reports.export',
            ],
        ],
        'ccibp' => [
            'label' => 'Специалист ЦКиБП',
            'permissions' => [
                'reference.view',
                'orders.view',
                'orders.view_all',
                'diaries.view',
                'diaries.view_all',
                'reports.view',
                'reports.view_all',
                'reports.export',
            ],
        ],
        'teacher' => [
            'label' => 'Преподаватель',
            'permissions' => ['diaries.view'],
        ],
        'student' => [
            'label' => 'Студент',
            'permissions' => ['diaries.view'],
        ],
        'subject_teacher' => [
            'label' => 'Внешний преподаватель (предмет)',
            'permissions' => ['diaries.view'],
        ],
        'class_teacher' => [
            'label' => 'Внешний преподаватель (группа)',
            'permissions' => ['diaries.view'],
        ],
    ],
];

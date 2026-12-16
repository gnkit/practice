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
                'orders.approve' => 'Согласование приказов',
                'orders.register' => 'Регистрация приказов и возврат согласованных приказов',
                'orders.revert_sign' => 'Откат подписи приказа на один шаг',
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
                'diaries.extend_submission' => 'Продление срока сдачи недель',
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
        'audit' => [
            'label' => 'Аудит',
            'permissions' => [
                'audit.view' => 'Просмотр журнала аудита',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Role families
    |--------------------------------------------------------------------------
    |
    | A user belongs to exactly one family. Student and external accounts have
    | exactly one role; staff accounts have one or more staff roles whose
    | permissions are combined. Custom roles are staff roles.
    |
    */

    'families' => [
        'admin' => ['admin'],
        'student' => ['student'],
        'external' => ['external_reviewer'],
        'staff' => [
            'rector',
            'vice_rector',
            'dean',
            'department_head',
            'department_staff',
            'academic_office',
            'teacher',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | System roles
    |--------------------------------------------------------------------------
    |
    | Seeded once. They cannot be deleted or renamed, but an admin may change
    | their permission set in the matrix within the role-family guard.
    |
    */

    'roles' => [
        'admin' => [
            'label' => 'Администратор',
            'permissions' => '*',
            'scope' => 'global',
        ],
        'rector' => [
            'label' => 'Ректор',
            'scope' => 'global',
            'permissions' => [
                'reference.view',
                'users.view',
                'users.view_all',
                'orders.view',
                'orders.view_all',
                'orders.approve',
                'assignments.manage',
                'diaries.view',
                'diaries.view_all',
                'diaries.manage',
                'diaries.extend_submission',
                'diaries.manage_past_submission',
                'diaries.regrade',
                'reports.view',
                'reports.view_all',
                'reports.export',
            ],
        ],
        'vice_rector' => [
            'label' => 'Проректор',
            'scope' => 'global',
            'permissions' => [
                'reference.view',
                'users.view',
                'users.view_all',
                'orders.view',
                'orders.view_all',
                'orders.approve',
                'assignments.manage',
                'diaries.view',
                'diaries.view_all',
                'diaries.manage',
                'diaries.extend_submission',
                'diaries.manage_past_submission',
                'diaries.regrade',
                'reports.view',
                'reports.view_all',
                'reports.export',
            ],
        ],
        'dean' => [
            'label' => 'Декан',
            'scope' => 'faculty',
            'permissions' => [
                'reference.view',
                'users.view',
                'orders.view',
                'orders.approve',
                'assignments.manage',
                'diaries.view',
                'diaries.manage',
                'diaries.extend_submission',
                'diaries.manage_past_submission',
                'diaries.regrade',
                'reports.view',
                'reports.export',
            ],
        ],
        'department_head' => [
            'label' => 'Заведующий кафедрой',
            'scope' => 'department',
            'permissions' => [
                'reference.view',
                'users.view',
                'orders.view',
                'orders.approve',
                'assignments.manage',
                'diaries.view',
                'diaries.manage',
                'diaries.extend_submission',
                'diaries.manage_past_submission',
                'diaries.regrade',
                'reports.view',
                'reports.export',
            ],
        ],
        'department_staff' => [
            'label' => 'Сотрудник кафедры',
            'scope' => 'department',
            'permissions' => [
                'reference.view',
                'users.view',
                'orders.view',
                'orders.manage',
                'assignments.manage',
                'diaries.view',
                'diaries.manage',
                'diaries.extend_submission',
                'diaries.manage_past_submission',
                'reports.view',
                'reports.export',
            ],
        ],
        'academic_office' => [
            'label' => 'Учебный отдел',
            'scope' => 'global',
            'permissions' => [
                'orders.view',
                'orders.view_all',
                'orders.approve',
                'orders.register',
            ],
        ],
        'teacher' => [
            'label' => 'Преподаватель',
            'permissions' => ['diaries.view'],
            'scope' => 'placement',
            'combinable' => true,
        ],
        'student' => [
            'label' => 'Студент',
            'permissions' => ['diaries.view'],
            'scope' => 'placement',
        ],
        'external_reviewer' => [
            'label' => 'Внешний оценивающий',
            'permissions' => ['diaries.view'],
            'scope' => 'placement',
            'combinable' => true,
        ],
    ],
];

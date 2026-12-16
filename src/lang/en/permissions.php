<?php

declare(strict_types=1);

return [
    'groups' => [
        'reference' => 'Reference data',
        'users' => 'Users',
        'orders' => 'Orders and assignments',
        'diary' => 'Diaries',
        'reports' => 'Reports',
        'roles' => 'Roles and permissions',
        'audit' => 'Audit',
    ],
    'items' => [
        'reference' => [
            'view' => 'View reference data',
            'manage' => 'Edit reference data',
        ],
        'users' => [
            'view' => 'View users in own scope',
            'view_all' => 'View all users',
            'manage' => 'Create, edit, roles, block',
            'import' => 'Import students and teachers',
        ],
        'orders' => [
            'view' => 'View orders, institutions and assignments',
            'view_all' => 'View all orders and assignments',
            'manage' => 'Create and edit orders and institutions',
            'approve' => 'Approve orders',
            'register' => 'Register orders and return approved orders',
            'revert_sign' => 'Revert an order signature by one step',
        ],
        'assignments' => [
            'manage' => 'Create and edit assignments',
        ],
        'diaries' => [
            'view' => 'View diaries and weeks',
            'view_all' => 'View all diaries and weeks',
            'manage' => 'Edit diaries and practice periods',
            'manage_past_submission' => 'Edit the period after the first submission',
            'extend_submission' => 'Extend week submission deadlines',
            'regrade' => 'Re-grade after the final grade is published',
        ],
        'reports' => [
            'view' => 'View reports',
            'view_all' => 'View all reports',
            'export' => 'Export reports to Excel',
        ],
        'roles' => [
            'view' => 'View roles',
            'manage' => 'Edit roles and permissions',
        ],
        'audit' => [
            'view' => 'View audit log',
        ],
    ],
];

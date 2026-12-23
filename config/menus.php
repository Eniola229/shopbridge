<?php

return [
    'app' => [
        ['header' => 'Start here'],
        ['label' => 'Home', 'icon' => 'house', 'route' => 'app.dashboard', 'patterns' => ['app.dashboard']],
        ['header' => 'Your shop'],
        ['label' => 'Products', 'icon' => 'package', 'route' => 'app.products.index', 'patterns' => ['app.products.*']],
        ['header' => 'Your account'],
        ['label' => 'Profile', 'icon' => 'user', 'route' => 'app.profile', 'patterns' => ['app.profile*']],
    ],
    'admin' => [
        ['header' => 'Overview'],
        ['label' => 'Overview', 'icon' => 'layout-dashboard', 'route' => 'admin.dashboard', 'patterns' => ['admin.dashboard']],
        ['header' => 'People'],
        ['label' => 'Users', 'icon' => 'users', 'route' => 'admin.customers.index', 'can' => 'customers.view', 'patterns' => ['admin.customers.*']],
        ['header' => 'System'],
        ['label' => 'Settings', 'icon' => 'settings', 'route' => 'admin.settings.index', 'can' => 'settings.view', 'patterns' => ['admin.settings.*']],
        ['header' => 'Admin team'],
        ['label' => 'Admins', 'icon' => 'shield-check', 'route' => 'admin.team.index', 'can' => 'admins.view', 'patterns' => ['admin.team.*']],
        ['label' => 'Roles', 'icon' => 'key-round', 'route' => 'admin.roles.index', 'can' => 'roles.manage', 'patterns' => ['admin.roles.*']],
        ['label' => 'Audit log', 'icon' => 'scroll-text', 'route' => 'admin.audit.index', 'can' => 'audit.view', 'patterns' => ['admin.audit.*']],
    ],
];

<?php

return [
    'app' => [
        ['header' => 'Start here'],
        ['label' => 'Home', 'icon' => 'house', 'route' => 'app.dashboard', 'patterns' => ['app.dashboard']],
        ['header' => 'Your shop'],
        ['label' => 'Products', 'icon' => 'package', 'route' => 'app.products.index', 'patterns' => ['app.products.*']],
        ['label' => 'Inventory', 'icon' => 'layers', 'route' => 'app.inventory.index', 'patterns' => ['app.inventory.*']],
        ['label' => 'Orders', 'icon' => 'shopping-bag', 'route' => 'app.orders.index', 'patterns' => ['app.orders.*']],
        ['label' => 'Customers', 'icon' => 'user', 'route' => 'app.customers.index', 'patterns' => ['app.customers.*']],
        ['label' => 'Discounts', 'icon' => 'tag', 'route' => 'app.discounts.index', 'patterns' => ['app.discounts.*']],
        ['label' => 'Business', 'icon' => 'store', 'route' => 'app.business.edit', 'patterns' => ['app.business.*']],
        ['label' => 'Team', 'icon' => 'users', 'route' => 'app.team.index', 'patterns' => ['app.team.*']],
        ['header' => 'Your account'],
        ['label' => 'Profile', 'icon' => 'user', 'route' => 'app.profile', 'patterns' => ['app.profile*']],
    ],
    'admin' => [
        ['header' => 'Overview'],
        ['label' => 'Overview', 'icon' => 'layout-dashboard', 'route' => 'admin.dashboard', 'patterns' => ['admin.dashboard']],
        ['header' => 'People'],
        ['label' => 'Users', 'icon' => 'users', 'route' => 'admin.customers.index', 'can' => 'customers.view', 'patterns' => ['admin.customers.*']],
        ['header' => 'Content'],
        ['label' => 'Legal pages', 'icon' => 'scroll-text', 'route' => 'admin.legal.index', 'can' => 'legal.view', 'patterns' => ['admin.legal.*']],
        ['header' => 'System'],
        ['label' => 'Website media', 'icon' => 'image', 'route' => 'admin.media.index', 'can' => 'media.manage', 'patterns' => ['admin.media.*']],
        ['label' => 'Settings', 'icon' => 'settings', 'route' => 'admin.settings.index', 'can' => 'settings.view', 'patterns' => ['admin.settings.*']],
        ['header' => 'Admin team'],
        ['label' => 'Admins', 'icon' => 'shield-check', 'route' => 'admin.team.index', 'can' => 'admins.view', 'patterns' => ['admin.team.*']],
        ['label' => 'Roles', 'icon' => 'key-round', 'route' => 'admin.roles.index', 'can' => 'roles.manage', 'patterns' => ['admin.roles.*']],
        ['label' => 'Audit log', 'icon' => 'scroll-text', 'route' => 'admin.audit.index', 'can' => 'audit.view', 'patterns' => ['admin.audit.*']],
    ],
];

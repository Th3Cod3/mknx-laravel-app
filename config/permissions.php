<?php

if (! function_exists('crudPermissions')) {
    /**
     * @return list<string>
     */
    function crudPermissions(bool $isChildSection = false): array
    {
        $append = ! $isChildSection ? ['list'] : [];

        return array_merge($append, [
            'view',
            'create',
            'update',
            'delete',
        ]);
    }
}

if (! function_exists('softDeletePermissions')) {
    /**
     * @return list<string>
     */
    function softDeletePermissions(): array
    {
        return [
            'restore',
            'forceDelete',
        ];
    }
}

return [
    'plan' => [
        ...crudPermissions(),
    ],
    'person' => [
        'review',
    ],
    'purchase' => [
        'list',
        'view',
    ],
    'access_grant' => [
        'update',
    ],
    'access' => [
        'change_password',
        'user' => [
            ...crudPermissions(),
        ],
        'permission' => [
            ...crudPermissions(),
        ],
        'role' => [
            ...crudPermissions(),
        ],
    ],
];

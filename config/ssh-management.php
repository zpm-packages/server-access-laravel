<?php

return [
	'sync_with_database' => false,

	'allow_manager_password_update' => (bool) env('SSH_MANAGEMENT_ALLOW_MANAGER_PASSWORD_UPDATE', false),

	'database_sync_schedule' => env('SSH_MANAGEMENT_DATABASE_SYNC_SCHEDULE', 'hourly'),

	'models' => [
		'server' => ZPMPackages\LaravelSshManagement\Models\SshServer::class,
		'user' => ZPMPackages\LaravelSshManagement\Models\SshUser::class,
		'key' => ZPMPackages\LaravelSshManagement\Models\SshKey::class,
	],

	'servers' => [
		'current-system' => [
			'name' => 'Current System',
			'host' => null,
			'port' => 22,
			'operating_system' => env('SSH_MANAGER_OS', PHP_OS_FAMILY === 'Windows' ? 'windows' : 'linux'),
			'manager_username' => env('SSH_MANAGER_USERNAME'),
			'manager_password' => env('SSH_MANAGER_PASSWORD'),
			'is_current_system' => true,
		],
	],
];

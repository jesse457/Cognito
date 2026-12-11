<?php

use Spatie\Permission\DefaultTeamResolver;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return [

    'models' => [

        /*
         * This setting names the Eloquent model used to retrieve permissions.
         * The model should use the Spatie Permission model. A custom model
         * must implement the Spatie Permission contract.
         */

        'permission' => Permission::class,

        /*
         * This setting names the Eloquent model used to retrieve roles.
         * The model should use the Spatie Role model. A custom model must
         * implement the Spatie Role contract.
         */

        'role' => Role::class,

        /*
         * This setting names the Eloquent model used to retrieve teams.
         * The default value is null. A custom model can be set when the
         * teams feature is used.
         */
        'team' => null,

        /*
         * This setting names the model used to resolve raw model IDs.
         * It is used by assignToModels, removeFromModels, and syncModels.
         * When this value is null, the guard model is used.
         */
        'default_model' => null,
    ],

    'table_names' => [

        /*
         * This setting names the table that stores roles.
         */

        'roles' => 'roles',

        /*
         * This setting names the table that stores permissions.
         */

        'permissions' => 'permissions',

        /*
         * This setting names the table that stores permissions assigned to
         * models.
         */

        'model_has_permissions' => 'model_has_permissions',

        /*
         * This setting names the table that stores roles assigned to models.
         */

        'model_has_roles' => 'model_has_roles',

        /*
         * This setting names the table that stores permissions assigned to
         * roles.
         */

        'role_has_permissions' => 'role_has_permissions',
    ],

    'column_names' => [
        /*
         * These settings name the pivot key columns. Set a value here to use
         * a column name other than the default.
         */
        'role_pivot_key' => null, // default 'role_id',
        'permission_pivot_key' => null, // default 'permission_id',

        /*
         * This setting names the related model primary key column.
         * The default column name is model_id. Set this value to model_uuid
         * when primary keys are UUID values.
         */

        'model_morph_key' => 'model_id',

        /*
         * This setting names the team foreign key column.
         * The default column name is team_id. Change this value when the
         * teams feature uses a different column name.
         */

        'team_foreign_key' => 'team_id',
    ],

    /*
     * When this value is true, the permission check method is registered on
     * the gate. Set this value to false to use custom permission check logic.
     */

    'register_permission_check_method' => true,

    /*
     * When this value is true, an Octane operation terminated listener is
     * registered. The listener refreshes permissions after each tick, task,
     * and request. Most applications do not need this listener.
     */
    'register_octane_reset_listener' => false,

    /*
     * When this value is true, events fire when a role or permission is
     * assigned or removed:
     * \Spatie\Permission\Events\RoleAttachedEvent
     * \Spatie\Permission\Events\RoleDetachedEvent
     * \Spatie\Permission\Events\PermissionAttachedEvent
     * \Spatie\Permission\Events\PermissionDetachedEvent
     *
     * Set this value to true and create listeners to use these events.
     */
    'events_enabled' => false,

    /*
     * When this value is true, the package uses the team foreign key for
     * teams. Set this value to true before running the migration if the
     * migration should create the team foreign key. If the migration already
     * ran, create a new migration to add the team foreign key to the roles,
     * model_has_roles, and model_has_permissions tables.
     */

    'teams' => false,

    /*
     * This setting names the class used to resolve the current team ID for
     * permissions.
     */
    'team_resolver' => DefaultTeamResolver::class,

    /*
     * When this value is true, the package uses Passport client credentials
     * to check permissions.
     */

    'use_passport_client_credentials' => false,

    /*
     * When this value is true, exception messages include the required
     * permission name. The default value is false because this information
     * can leak application details.
     */

    'display_permission_in_exception' => false,

    /*
     * When this value is true, exception messages include the required role
     * name. The default value is false because this information can leak
     * application details.
     */

    'display_role_in_exception' => false,

    /*
     * Wildcard permission lookups are disabled by default. See the package
     * documentation for the supported syntax.
     */

    'enable_wildcard_permission' => false,

    /*
     * This setting names the class used to interpret wildcard permissions.
     * Uncomment the setting and set a custom class name to change the
     * delimiters.
     */
    // 'wildcard_permission' => Spatie\Permission\WildcardPermission::class,

    /* Cache settings for roles and permissions. */

    'cache' => [

        /*
         * Permissions are cached for 24 hours by default. The cache is
         * cleared automatically when permissions or roles change.
         */

        'expiration_time' => DateInterval::createFromDateString('24 hours'),

        /*
         * This setting names the cache key used to store all permissions.
         */

        'key' => 'spatie.permission.cache',

        /*
         * This setting names the cache store used for permission and role
         * caching. The value default uses the default store from the cache
         * configuration file.
         */

        'store' => 'default',

        /*
         * These columns are excluded from the permission cache. Models
         * loaded from the cache do not have these attributes. Never exclude
         * the primary key, name, guard_name, or the team foreign key.
         */

        // 'column_names_except' => ['created_at', 'updated_at', 'deleted_at'],
    ],
];

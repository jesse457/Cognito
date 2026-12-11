<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Defines the permissions that roles can grant.
 *
 * Policies decide whether a user may perform an action on a particular model. Controllers do not read these values directly.
 */
enum Permission: string
{
    case ViewAdminConsole = 'view-admin-console';
    case ManageUsers = 'manage-users';
    case ManageCourses = 'manage-courses';
    case ManageCurriculum = 'manage-curriculum';
    case ManageClassrooms = 'manage-classrooms';
    case ModerateCalls = 'moderate-calls';
    case ManageClassMaterials = 'manage-class-materials';
    case ConfirmPayments = 'confirm-payments';
    case Learn = 'learn';
    case AskQuestions = 'ask-questions';
    case UseAssistant = 'use-assistant';

    /**
     * Returns all values that are stored as Spatie permission names.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $permission): string => $permission->value, self::cases());
    }

    /** Returns the display label for this permission. */
    public function label(): string
    {
        return match ($this) {
            self::ViewAdminConsole => 'View admin console',
            self::ManageUsers => 'Manage users',
            self::ManageCourses => 'Manage courses',
            self::ManageCurriculum => 'Manage curriculum',
            self::ManageClassrooms => 'Manage classrooms',
            self::ModerateCalls => 'Moderate live calls',
            self::ManageClassMaterials => 'Manage class materials',
            self::ConfirmPayments => 'Confirm course payments',
            self::Learn => 'Learn in enrolled courses',
            self::AskQuestions => 'Ask and answer questions',
            self::UseAssistant => 'Use the role assistant',
        };
    }
}

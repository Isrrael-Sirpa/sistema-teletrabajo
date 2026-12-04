<?php

namespace App\Support;

use App\Enums\PermissionName;
use App\Models\User;

final class CareerHeadDelegationCatalog
{
    /** @return array<int, PermissionName> */
    public static function permissions(): array
    {
        return [
            PermissionName::UNITS_VIEW,
            PermissionName::USERS_VIEW,
            PermissionName::USERS_CREATE,
            PermissionName::USERS_UPDATE,
            PermissionName::USERS_ACTIVATE,
            PermissionName::USERS_DEACTIVATE,
            PermissionName::USERS_RESET_PASSWORD,
            PermissionName::USERS_ASSIGN_ROLES,
            PermissionName::DOCUMENT_TYPES_VIEW,
            PermissionName::DOCUMENTS_VIEW,
            PermissionName::DOCUMENTS_CREATE,
            PermissionName::DOCUMENTS_UPDATE_DRAFT,
            PermissionName::DOCUMENTS_DISCARD_DRAFT,
            PermissionName::DOCUMENTS_SEND,
            PermissionName::DOCUMENTS_ASSISTANT_REVIEW,
            PermissionName::DOCUMENTS_DOWNLOAD,
            PermissionName::DOCUMENTS_VERSION,
            PermissionName::DOCUMENTS_COMMENT,
            PermissionName::DOCUMENTS_GRANT_ACCESS,
            PermissionName::DOCUMENTS_VIEW_HISTORY,
            PermissionName::REPORTS_VIEW_UNIT,
            PermissionName::REPORTS_EXPORT,
        ];
    }

    /** @return array<string, array<int, PermissionName>> */
    public static function groups(): array
    {
        return [
            'Gestión de usuarios' => [
                PermissionName::USERS_VIEW,
                PermissionName::USERS_CREATE,
                PermissionName::USERS_UPDATE,
                PermissionName::USERS_ACTIVATE,
                PermissionName::USERS_DEACTIVATE,
                PermissionName::USERS_RESET_PASSWORD,
                PermissionName::USERS_ASSIGN_ROLES,
            ],
            'Documentos' => [
                PermissionName::DOCUMENTS_VIEW,
                PermissionName::DOCUMENTS_CREATE,
                PermissionName::DOCUMENTS_UPDATE_DRAFT,
                PermissionName::DOCUMENTS_DISCARD_DRAFT,
                PermissionName::DOCUMENTS_SEND,
                PermissionName::DOCUMENTS_ASSISTANT_REVIEW,
                PermissionName::DOCUMENTS_DOWNLOAD,
                PermissionName::DOCUMENTS_VERSION,
                PermissionName::DOCUMENTS_COMMENT,
                PermissionName::DOCUMENTS_GRANT_ACCESS,
                PermissionName::DOCUMENTS_VIEW_HISTORY,
            ],
            'Reportes' => [
                PermissionName::REPORTS_VIEW_UNIT,
                PermissionName::REPORTS_EXPORT,
            ],
            'Estructura institucional' => [
                PermissionName::UNITS_VIEW,
                PermissionName::DOCUMENT_TYPES_VIEW,
            ],
        ];
    }

    public static function groupFor(string $permission): string
    {
        foreach (self::groups() as $group => $permissions) {
            if (in_array($permission, array_map(fn (PermissionName $item): string => $item->value, $permissions), true)) {
                return $group;
            }
        }

        return 'Otras funciones';
    }

    /** @return array<string, array<int, PermissionName>> */
    public static function groupsFor(User $delegator, User $delegate): array
    {
        $delegatorPermissions = $delegator->getAllPermissions()->pluck('name')->all();
        $delegatePermissions = $delegate->getAllPermissions()->pluck('name')->all();

        return collect(self::groups())
            ->map(function (array $permissions) use ($delegatorPermissions, $delegatePermissions): array {
                return array_values(array_filter($permissions, function (PermissionName $permission) use ($delegatorPermissions, $delegatePermissions): bool {
                    if (! in_array($permission->value, $delegatorPermissions, true)) {
                        return false;
                    }

                    // Esta delegación especial permite enviar sin la aprobación previa.
                    return $permission === PermissionName::DOCUMENTS_SEND
                        || ! in_array($permission->value, $delegatePermissions, true);
                }));
            })
            ->filter(fn (array $permissions): bool => $permissions !== [])
            ->all();
    }

    /** @return array<int, string> */
    public static function valuesFor(User $delegator, User $delegate): array
    {
        return collect(self::groupsFor($delegator, $delegate))
            ->flatten()
            ->map(fn (PermissionName $permission): string => $permission->value)
            ->values()
            ->all();
    }

    /**
     * Algunas acciones no tienen sentido por sí solas: para crear, editar,
     * activar o restablecer cuentas primero se necesita poder abrir el listado.
     * Crear también requiere asignar el rol inicial de la cuenta.
     *
     * @param array<int, string> $permissions
     * @return array<int, string>
     */
    public static function expandDependencies(array $permissions): array
    {
        $permissions = array_values(array_unique($permissions));
        $userActions = [
            PermissionName::USERS_CREATE->value,
            PermissionName::USERS_UPDATE->value,
            PermissionName::USERS_ACTIVATE->value,
            PermissionName::USERS_DEACTIVATE->value,
            PermissionName::USERS_RESET_PASSWORD->value,
            PermissionName::USERS_ASSIGN_ROLES->value,
        ];

        if (array_intersect($permissions, $userActions) !== []) {
            $permissions[] = PermissionName::USERS_VIEW->value;
        }

        if (in_array(PermissionName::USERS_CREATE->value, $permissions, true)) {
            $permissions[] = PermissionName::USERS_ASSIGN_ROLES->value;
        }

        return array_values(array_unique($permissions));
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (PermissionName $permission): string => $permission->value, self::permissions());
    }

    public static function contains(string|PermissionName $permission): bool
    {
        $value = $permission instanceof PermissionName ? $permission->value : $permission;

        return in_array($value, self::values(), true);
    }
}

import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { Lock, Search, ShieldCheck, UserCheck, UserX } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Badge } from '@/shared/components/ui/badge/badge';
import { Button } from '@/shared/components/ui/button/button';
import { Input } from '@/shared/components/ui/input/input';
import type { BreadcrumbItem } from '@/shared/types';
import {
    governanceRoutes,
    sendGovernanceRequest,
} from '../../api/governance-api';
import type {
    AdminUserItem,
    AssignableRoleOption,
    PermissionCatalogItem,
    UserGovernanceCapabilities,
    UserManagementPageProps,
} from '../../types/governance.types';

function UserAuthorizationCard({
    user,
    availableRoles,
    availablePermissions,
    capabilities,
    onError,
}: {
    user: AdminUserItem;
    availableRoles: AssignableRoleOption[];
    availablePermissions: PermissionCatalogItem[];
    capabilities: UserGovernanceCapabilities;
    onError: (message: string | null) => void;
}) {
    const { t } = useTranslation('common');
    const [selectedRoles, setSelectedRoles] = useState<string[]>(user.roles);
    const [selectedDirectPermissions, setSelectedDirectPermissions] = useState<
        string[]
    >(user.direct_permissions);
    const [busy, setBusy] = useState(false);

    const targetIsSuperAdmin = user.roles.includes('super-admin');
    const isLockedForActor = targetIsSuperAdmin && !capabilities.isSuperAdmin;

    function toggleRole(roleName: string): void {
        setSelectedRoles((current) =>
            current.includes(roleName)
                ? current.filter((item) => item !== roleName)
                : [...current, roleName],
        );
    }

    function toggleDirectPermission(permissionName: string): void {
        setSelectedDirectPermissions((current) =>
            current.includes(permissionName)
                ? current.filter((item) => item !== permissionName)
                : [...current, permissionName],
        );
    }

    async function handleSaveAuthorization(): Promise<void> {
        setBusy(true);
        onError(null);

        try {
            const payload: { roles: string[]; permissions?: string[] } = {
                roles: selectedRoles,
            };

            if (capabilities.canManageDirectPermissions) {
                payload.permissions = selectedDirectPermissions;
            }

            await sendGovernanceRequest(
                governanceRoutes.syncUserAuthorization(user.id),
                payload,
            );
            router.reload();
        } catch (error: unknown) {
            onError(error instanceof Error ? error.message : 'Request failed');
        } finally {
            setBusy(false);
        }
    }

    async function handleStatusMutation(payload: {
        is_active?: boolean;
        anonymize?: boolean;
    }): Promise<void> {
        setBusy(true);
        onError(null);

        try {
            await sendGovernanceRequest(
                governanceRoutes.updateUserStatus(user.id),
                payload,
            );
            router.reload();
        } catch (error: unknown) {
            onError(error instanceof Error ? error.message : 'Request failed');
        } finally {
            setBusy(false);
        }
    }

    return (
        <li
            className="flex flex-col gap-4 rounded-xl border border-border bg-card p-5"
            data-test={`admin-user-card-${user.id}`}
        >
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="flex flex-col gap-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <span
                            dir="auto"
                            className="text-base font-semibold text-foreground"
                        >
                            {user.name}
                        </span>
                        <Badge
                            variant={user.is_active ? 'secondary' : 'outline'}
                        >
                            {user.is_active
                                ? t('governance.common.active')
                                : t('governance.common.inactive')}
                        </Badge>
                        {user.is_anonymized && (
                            <Badge variant="destructive">
                                {t('governance.users.anonymizedBadge')}
                            </Badge>
                        )}
                        {targetIsSuperAdmin && (
                            <Badge variant="default" className="gap-1">
                                <ShieldCheck
                                    className="size-3"
                                    aria-hidden="true"
                                />
                                <span>super-admin</span>
                            </Badge>
                        )}
                    </div>
                    <span dir="ltr" className="text-xs text-muted-foreground">
                        {user.email}
                    </span>
                </div>

                {!isLockedForActor && !user.is_anonymized && (
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={busy}
                            onClick={() =>
                                void handleStatusMutation({
                                    is_active: !user.is_active,
                                })
                            }
                            className="gap-1.5"
                            data-test={`toggle-user-active-${user.id}`}
                        >
                            {user.is_active ? (
                                <UserX
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                            ) : (
                                <UserCheck
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                            )}
                            <span>
                                {user.is_active
                                    ? t('governance.users.deactivateUserButton')
                                    : t('governance.users.activateUserButton')}
                            </span>
                        </Button>

                        <Button
                            type="button"
                            variant="destructive"
                            size="sm"
                            disabled={busy}
                            onClick={() =>
                                void handleStatusMutation({ anonymize: true })
                            }
                            data-test={`anonymize-user-${user.id}`}
                        >
                            {t('governance.users.anonymizeUserButton')}
                        </Button>
                    </div>
                )}
            </div>

            {isLockedForActor ? (
                <div
                    className="flex items-center gap-2 rounded-lg border border-border/70 bg-muted/30 px-3 py-2 text-xs text-muted-foreground"
                    data-test={`super-admin-locked-notice-${user.id}`}
                >
                    <Lock className="size-3.5 shrink-0" aria-hidden="true" />
                    <span>{t('governance.users.superAdminLockedHint')}</span>
                </div>
            ) : (
                !user.is_anonymized && (
                    <div className="grid grid-cols-1 gap-4 border-t border-border pt-4 lg:grid-cols-2">
                        {/* Multi-Role Checkboxes */}
                        <div className="flex flex-col gap-2">
                            <h3 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                {t('governance.users.assignedRolesHeading')}
                            </h3>
                            <div className="flex flex-wrap gap-2">
                                {availableRoles.map((roleOption) => {
                                    const roleDisabled =
                                        ((roleOption.name === 'super-admin' ||
                                            roleOption.name === 'admin') &&
                                            !capabilities.isSuperAdmin) ||
                                        (roleOption.grants_roles_manage &&
                                            !capabilities.canManageDirectPermissions);

                                    return (
                                        <label
                                            key={roleOption.id}
                                            className="inline-flex items-center gap-1.5 rounded-lg border border-border bg-muted/20 px-2.5 py-1.5 text-xs text-foreground"
                                        >
                                            <input
                                                type="checkbox"
                                                checked={selectedRoles.includes(
                                                    roleOption.name,
                                                )}
                                                disabled={busy || roleDisabled}
                                                onChange={() =>
                                                    toggleRole(roleOption.name)
                                                }
                                                data-test={`user-${user.id}-role-${roleOption.name}`}
                                            />
                                            <span>{roleOption.name}</span>
                                        </label>
                                    );
                                })}
                            </div>
                        </div>

                        {/* Optional Direct Permissions */}
                        <div className="flex flex-col gap-2">
                            <h3 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                {t('governance.users.directPermissionsHeading')}
                            </h3>

                            {!capabilities.canManageDirectPermissions ? (
                                <p
                                    className="text-xs text-muted-foreground"
                                    data-test={`direct-permissions-locked-${user.id}`}
                                >
                                    {t(
                                        'governance.users.directPermissionsLockedHint',
                                    )}
                                </p>
                            ) : (
                                <div className="flex max-h-36 flex-wrap gap-1.5 overflow-y-auto rounded-lg border border-border/70 p-2.5">
                                    {availablePermissions.map((perm) => (
                                        <label
                                            key={perm.name}
                                            className="inline-flex items-center gap-1 rounded border border-border/60 px-2 py-1 text-[11px] text-foreground"
                                        >
                                            <input
                                                type="checkbox"
                                                checked={selectedDirectPermissions.includes(
                                                    perm.name,
                                                )}
                                                disabled={busy}
                                                onChange={() =>
                                                    toggleDirectPermission(
                                                        perm.name,
                                                    )
                                                }
                                                data-test={`user-${user.id}-perm-${perm.name}`}
                                            />
                                            <span>{perm.name}</span>
                                        </label>
                                    ))}
                                </div>
                            )}
                        </div>

                        <div className="flex justify-end lg:col-span-2">
                            <Button
                                type="button"
                                size="sm"
                                disabled={busy}
                                onClick={() => void handleSaveAuthorization()}
                                data-test={`save-user-auth-${user.id}`}
                            >
                                {busy
                                    ? t('governance.common.saving')
                                    : t('governance.users.saveAuthButton')}
                            </Button>
                        </div>
                    </div>
                )
            )}
        </li>
    );
}

export default function UserManagementPage({
    users,
    availableRoles,
    availablePermissions,
    filters,
    capabilities,
}: UserManagementPageProps) {
    const { t } = useTranslation('common');
    const pageTitle = t('governance.users.pageTitle');

    const [searchQuery, setSearchQuery] = useState(filters.q ?? '');
    const [roleFilter, setRoleFilter] = useState(filters.role ?? '');
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    useEffect(() => {
        setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
            breadcrumbs: [
                {
                    title: pageTitle,
                    href: governanceRoutes.usersPage(),
                },
            ],
        });
    }, [pageTitle]);

    function handleFilterSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        router.visit(
            governanceRoutes.usersPageUrl({
                q: searchQuery,
                role: roleFilter || null,
                is_active: filters.is_active,
            }),
        );
    }

    const currentPage = users.meta?.current_page ?? 1;
    const lastPage = users.meta?.last_page ?? 1;

    return (
        <>
            <Head title={pageTitle} />

            <div className="mx-auto flex w-full max-w-6xl flex-col gap-8 px-4 py-8 sm:px-6 lg:px-8">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div className="flex flex-col gap-1.5">
                        <h1 className="text-2xl font-semibold tracking-tight text-foreground sm:text-3xl">
                            {pageTitle}
                        </h1>
                        <p className="max-w-3xl text-sm text-muted-foreground">
                            {t('governance.users.pageSubtitle')}
                        </p>
                    </div>

                    <form
                        onSubmit={handleFilterSubmit}
                        className="flex flex-wrap items-center gap-2"
                        data-test="user-governance-filter-form"
                    >
                        <Input
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            placeholder={t(
                                'governance.users.searchPlaceholder',
                            )}
                            className="w-56"
                        />
                        <select
                            value={roleFilter}
                            onChange={(e) => setRoleFilter(e.target.value)}
                            className="flex h-9 rounded-md border border-input bg-transparent px-3 py-1 text-sm text-foreground"
                        >
                            <option value="">
                                {t('governance.users.allRolesFilter')}
                            </option>
                            {availableRoles.map((role) => (
                                <option key={role.id} value={role.name}>
                                    {role.name}
                                </option>
                            ))}
                        </select>
                        <Button type="submit" variant="secondary" size="sm">
                            <Search className="size-3.5" aria-hidden="true" />
                        </Button>
                    </form>
                </header>

                {errorMessage && (
                    <div
                        role="alert"
                        className="rounded-xl border border-destructive/40 bg-destructive/10 px-4 py-3 text-sm text-destructive"
                        data-test="users-error-banner"
                    >
                        {errorMessage}
                    </div>
                )}

                {users.data.length === 0 ? (
                    <p className="rounded-xl border border-dashed border-border p-6 text-sm text-muted-foreground">
                        {t('governance.users.empty')}
                    </p>
                ) : (
                    <ul className="flex flex-col gap-4">
                        {users.data.map((user) => (
                            <UserAuthorizationCard
                                key={user.id}
                                user={user}
                                availableRoles={availableRoles}
                                availablePermissions={availablePermissions}
                                capabilities={capabilities}
                                onError={setErrorMessage}
                            />
                        ))}
                    </ul>
                )}

                {lastPage > 1 && (
                    <nav
                        aria-label={t('navigation.paginationAriaLabel')}
                        className="flex items-center justify-between gap-3"
                    >
                        {currentPage > 1 ? (
                            <Button variant="outline" size="sm" asChild>
                                <Link
                                    href={governanceRoutes.usersPageUrl({
                                        q: filters.q,
                                        role: filters.role,
                                        is_active: filters.is_active,
                                        page: currentPage - 1,
                                    })}
                                >
                                    {t('actions.previous')}
                                </Link>
                            </Button>
                        ) : (
                            <span />
                        )}

                        {currentPage < lastPage && (
                            <Button variant="outline" size="sm" asChild>
                                <Link
                                    href={governanceRoutes.usersPageUrl({
                                        q: filters.q,
                                        role: filters.role,
                                        is_active: filters.is_active,
                                        page: currentPage + 1,
                                    })}
                                >
                                    {t('actions.next')}
                                </Link>
                            </Button>
                        )}
                    </nav>
                )}
            </div>
        </>
    );
}

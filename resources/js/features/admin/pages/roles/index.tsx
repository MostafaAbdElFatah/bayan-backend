import { Head, router, setLayoutProps } from '@inertiajs/react';
import { Lock, Plus, Shield, Trash2 } from 'lucide-react';
import { type FormEvent, useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Badge } from '@/shared/components/ui/badge/badge';
import { Button } from '@/shared/components/ui/button/button';
import { Input } from '@/shared/components/ui/input/input';
import { Label } from '@/shared/components/ui/label/label';
import type { BreadcrumbItem } from '@/shared/types';
import {
    governanceRoutes,
    sendGovernanceRequest,
} from '../../api/governance-api';
import type {
    AdminRoleItem,
    PermissionCatalogItem,
    RoleManagementPageProps,
} from '../../types/governance.types';

function RoleMatrixCard({
    role,
    groupedPermissions,
    onError,
}: {
    role: AdminRoleItem;
    groupedPermissions: Array<[string, PermissionCatalogItem[]]>;
    onError: (message: string | null) => void;
}) {
    const { t } = useTranslation('common');
    const [selectedPermissions, setSelectedPermissions] = useState<string[]>(
        role.permissions,
    );
    const [busy, setBusy] = useState(false);

    function togglePermission(name: string): void {
        if (role.is_system) {
            return;
        }

        setSelectedPermissions((current) =>
            current.includes(name)
                ? current.filter((item) => item !== name)
                : [...current, name],
        );
    }

    async function handleSaveCustomRole(): Promise<void> {
        setBusy(true);
        onError(null);

        try {
            await sendGovernanceRequest(governanceRoutes.updateRole(role.id), {
                permissions: selectedPermissions,
            });
            router.reload();
        } catch (error: unknown) {
            onError(error instanceof Error ? error.message : 'Request failed');
        } finally {
            setBusy(false);
        }
    }

    async function handleDeleteCustomRole(): Promise<void> {
        setBusy(true);
        onError(null);

        try {
            await sendGovernanceRequest(governanceRoutes.destroyRole(role.id));
            router.reload();
        } catch (error: unknown) {
            onError(error instanceof Error ? error.message : 'Request failed');
        } finally {
            setBusy(false);
        }
    }

    return (
        <section
            className="flex flex-col gap-4 rounded-xl border border-border bg-card p-5"
            data-test={`role-matrix-card-${role.name}`}
        >
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="flex flex-col gap-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <Shield
                            className="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <h2
                            dir="ltr"
                            className="text-base font-semibold text-foreground"
                        >
                            {role.name}
                        </h2>
                        {role.is_system ? (
                            <Badge
                                variant="default"
                                className="gap-1"
                                data-test={`system-role-badge-${role.name}`}
                            >
                                <Lock className="size-3" aria-hidden="true" />
                                <span>
                                    {t(
                                        'governance.common.systemProtectedBadge',
                                    )}
                                </span>
                            </Badge>
                        ) : (
                            <Badge
                                variant="secondary"
                                data-test={`custom-role-badge-${role.name}`}
                            >
                                {t('governance.common.customRoleBadge')}
                            </Badge>
                        )}
                        {typeof role.users_count === 'number' && (
                            <Badge variant="outline">
                                {t('governance.roles.usersAssignedCount', {
                                    count: role.users_count,
                                })}
                            </Badge>
                        )}
                    </div>

                    {role.is_system && (
                        <p className="text-xs text-muted-foreground">
                            {t('governance.roles.systemRoleReadOnlyNotice')}
                        </p>
                    )}
                </div>

                {!role.is_system && (
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            size="sm"
                            disabled={busy}
                            onClick={() => void handleSaveCustomRole()}
                            data-test={`save-custom-role-${role.name}`}
                        >
                            {busy
                                ? t('governance.common.saving')
                                : t('governance.roles.savePermissionsButton')}
                        </Button>

                        <Button
                            type="button"
                            variant="destructive"
                            size="sm"
                            disabled={busy}
                            onClick={() => void handleDeleteCustomRole()}
                            className="gap-1.5"
                            data-test={`delete-custom-role-${role.name}`}
                        >
                            <Trash2 className="size-3.5" aria-hidden="true" />
                            <span>
                                {t('governance.roles.deleteRoleButton')}
                            </span>
                        </Button>
                    </div>
                )}
            </div>

            <div className="grid grid-cols-1 gap-3 border-t border-border pt-4 sm:grid-cols-2 lg:grid-cols-3">
                {groupedPermissions.map(([domain, domainItems]) => (
                    <div
                        key={domain}
                        className="flex flex-col gap-1.5 rounded-lg border border-border/70 bg-muted/20 p-3"
                    >
                        <span
                            dir="ltr"
                            className="text-xs font-semibold text-muted-foreground uppercase"
                        >
                            {domain}
                        </span>
                        <div className="flex flex-col gap-1">
                            {domainItems.map((perm) => (
                                <label
                                    key={perm.name}
                                    className="inline-flex items-center gap-2 text-xs text-foreground"
                                >
                                    <input
                                        type="checkbox"
                                        checked={selectedPermissions.includes(
                                            perm.name,
                                        )}
                                        disabled={role.is_system || busy}
                                        onChange={() =>
                                            togglePermission(perm.name)
                                        }
                                        data-test={`role-${role.name}-perm-${perm.name}`}
                                    />
                                    <span dir="ltr">{perm.name}</span>
                                </label>
                            ))}
                        </div>
                    </div>
                ))}
            </div>
        </section>
    );
}

export default function RoleManagementPage({
    roles,
    permissions,
}: RoleManagementPageProps) {
    const { t } = useTranslation('common');
    const pageTitle = t('governance.roles.pageTitle');

    const [newRoleName, setNewRoleName] = useState('');
    const [newRolePermissions, setNewRolePermissions] = useState<string[]>([]);
    const [busy, setBusy] = useState(false);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    useEffect(() => {
        setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
            breadcrumbs: [
                {
                    title: pageTitle,
                    href: governanceRoutes.rolesPage(),
                },
            ],
        });
    }, [pageTitle]);

    const groupedPermissions = useMemo(() => {
        const map = new Map<string, PermissionCatalogItem[]>();
        for (const item of permissions) {
            const list = map.get(item.domain) ?? [];
            list.push(item);
            map.set(item.domain, list);
        }
        return Array.from(map.entries());
    }, [permissions]);

    function toggleNewRolePermission(name: string): void {
        setNewRolePermissions((current) =>
            current.includes(name)
                ? current.filter((item) => item !== name)
                : [...current, name],
        );
    }

    async function handleCreateCustomRole(
        event: FormEvent<HTMLFormElement>,
    ): Promise<void> {
        event.preventDefault();
        setBusy(true);
        setErrorMessage(null);

        try {
            await sendGovernanceRequest(governanceRoutes.storeRole(), {
                name: newRoleName,
                permissions: newRolePermissions,
            });
            setNewRoleName('');
            setNewRolePermissions([]);
            router.reload();
        } catch (error: unknown) {
            setErrorMessage(
                error instanceof Error ? error.message : 'Request failed',
            );
        } finally {
            setBusy(false);
        }
    }

    return (
        <>
            <Head title={pageTitle} />

            <div className="mx-auto flex w-full max-w-6xl flex-col gap-8 px-4 py-8 sm:px-6 lg:px-8">
                <header className="flex flex-col gap-1.5">
                    <h1 className="text-2xl font-semibold tracking-tight text-foreground sm:text-3xl">
                        {pageTitle}
                    </h1>
                    <p className="max-w-3xl text-sm text-muted-foreground">
                        {t('governance.roles.pageSubtitle')}
                    </p>
                </header>

                {errorMessage && (
                    <div
                        role="alert"
                        className="rounded-xl border border-destructive/40 bg-destructive/10 px-4 py-3 text-sm text-destructive"
                        data-test="roles-error-banner"
                    >
                        {errorMessage}
                    </div>
                )}

                {/* Create Custom Role Composer */}
                <form
                    onSubmit={(e) => void handleCreateCustomRole(e)}
                    className="flex flex-col gap-4 rounded-xl border border-border bg-card p-5"
                    data-test="create-custom-role-form"
                >
                    <h2 className="text-base font-semibold text-foreground">
                        {t('governance.roles.createHeading')}
                    </h2>

                    <div className="flex flex-col gap-1.5 sm:max-w-md">
                        <Label htmlFor="custom-role-name">
                            {t('governance.roles.roleNameLabel')}
                        </Label>
                        <Input
                            id="custom-role-name"
                            dir="ltr"
                            value={newRoleName}
                            onChange={(e) => setNewRoleName(e.target.value)}
                            placeholder={t(
                                'governance.roles.roleNamePlaceholder',
                            )}
                            required
                        />
                    </div>

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {groupedPermissions.map(([domain, domainItems]) => (
                            <div
                                key={domain}
                                className="flex flex-col gap-1.5 rounded-lg border border-border/70 bg-muted/20 p-3"
                            >
                                <span
                                    dir="ltr"
                                    className="text-xs font-semibold text-muted-foreground uppercase"
                                >
                                    {domain}
                                </span>
                                <div className="flex flex-col gap-1">
                                    {domainItems.map((perm) => (
                                        <label
                                            key={perm.name}
                                            className="inline-flex items-center gap-2 text-xs text-foreground"
                                        >
                                            <input
                                                type="checkbox"
                                                checked={newRolePermissions.includes(
                                                    perm.name,
                                                )}
                                                disabled={busy}
                                                onChange={() =>
                                                    toggleNewRolePermission(
                                                        perm.name,
                                                    )
                                                }
                                            />
                                            <span dir="ltr">{perm.name}</span>
                                        </label>
                                    ))}
                                </div>
                            </div>
                        ))}
                    </div>

                    <div className="flex justify-end">
                        <Button
                            type="submit"
                            size="sm"
                            disabled={busy}
                            className="gap-1.5"
                        >
                            <Plus className="size-3.5" aria-hidden="true" />
                            <span>
                                {busy
                                    ? t('governance.common.saving')
                                    : t('governance.roles.createButton')}
                            </span>
                        </Button>
                    </div>
                </form>

                {/* Role & 19-Permission Matrix Cards */}
                <div
                    className="flex flex-col gap-4"
                    data-test="roles-permission-matrix-list"
                >
                    {roles.map((role) => (
                        <RoleMatrixCard
                            key={role.id}
                            role={role}
                            groupedPermissions={groupedPermissions}
                            onError={setErrorMessage}
                        />
                    ))}
                </div>
            </div>
        </>
    );
}

import React, { useState, useEffect, useMemo, useRef } from 'react';
import { Head, Link, useForm, router, usePage } from '@inertiajs/react';
import AuthenticatedLayout from '../Layouts/AuthenticatedLayout';
import SuperAdminCreateModal from '../Employees/Components/SuperAdminCreateModal';
import EmulateUserButton from '@/Components/EmulateUserButton';
import { toSafePublicUrl } from '@/lib/constructionDocuments';
import {
    ShieldCheck,
    UserCheck,
    UserPlus,
    Search,
    X,
    Mail,
    Phone,
    UserX,
    Check,
    AlertCircle,
    Shield,
    Key,
    Edit3,
    Building,
} from 'lucide-react';

export default function SuperAdminsIndex({ superAdmins, admins, constructionRoles = [], filters }) {
    const { auth } = usePage().props;
    const currentUser = auth?.user;
    const activeRole = auth?.active_role;
    const activeRoleSlug = String(activeRole?.slug || activeRole || '').toLowerCase();
    const canCreateAdmin = activeRoleSlug
        ? ['admin', 'super_admin', 'superadmin', 'crm_super_admin'].includes(activeRoleSlug)
        : auth?.guard === 'superadmin';
    const isProjectOwner = auth?.guard === 'superadmin' && (currentUser?.is_project_owner == 1 || (currentUser && (currentUser.id == 1 || currentUser.id === '1')));

    const initialTab = () => {
        if (filters?.tab === 'admin' || filters?.tab === 'superadmin') {
            return filters.tab;
        }
        return isProjectOwner ? 'superadmin' : 'admin';
    };

    const [search, setSearch] = useState(filters?.search || '');
    const [isCreateModalOpen, setIsCreateModalOpen] = useState(false);
    const [activeTab, setActiveTab] = useState(initialTab); // 'superadmin' or 'admin'
    const lastSearchSentRef = useRef(filters?.search || '');

    // Instant client-side filtering whenever query has at least 3 characters
    const filterUsers = (list) => {
        const trimmed = String(search || '').trim().toLowerCase();
        if (trimmed.length < 3) return list || [];
        return (list || []).filter((user) => {
            const name = String(user.name || '').toLowerCase();
            const email = String(user.email || '').toLowerCase();
            const username = String(user.username || '').toLowerCase();
            const phone = String(user.phone || '').toLowerCase();
            const companyName = String(user.company?.name || user.company_name || '').toLowerCase();
            const role = String(user.assigned_role_names?.[0] || user.role_slug || '').toLowerCase();

            return (
                name.includes(trimmed) ||
                email.includes(trimmed) ||
                username.includes(trimmed) ||
                phone.includes(trimmed) ||
                companyName.includes(trimmed) ||
                role.includes(trimmed)
            );
        });
    };

    const displayedSuperAdmins = useMemo(() => filterUsers(superAdmins), [superAdmins, search]);
    const displayedAdmins = useMemo(() => filterUsers(admins), [admins, search]);

    // Auto-search: trigger search when 3+ chars, and reset when cleared (< 3 chars)
    useEffect(() => {
        const timer = setTimeout(() => {
            const trimmed = String(search || '').trim();
            const lastSent = String(lastSearchSentRef.current || '').trim();

            if (trimmed.length >= 3) {
                if (trimmed !== lastSent) {
                    lastSearchSentRef.current = trimmed;
                    router.get(
                        route('super.super_admins.index'),
                        { search: trimmed, tab: activeTab },
                        { preserveState: true, replace: true, preserveScroll: true }
                    );
                }
            } else if (lastSent !== '' && trimmed.length === 0) {
                lastSearchSentRef.current = '';
                router.get(
                    route('super.super_admins.index'),
                    { tab: activeTab },
                    { preserveState: true, replace: true, preserveScroll: true }
                );
            }
        }, 400);

        return () => clearTimeout(timer);
    }, [search, activeTab]);

    // Change Password Modal State
    const [passwordModalUser, setPasswordModalUser] = useState(null);
    const passwordForm = useForm({
        password: '',
        password_confirmation: '',
    });

    // Change Role Modal State
    const [roleModalUser, setRoleModalUser] = useState(null);
    const roleForm = useForm({
        role_slug: 'admin',
    });

    const handleSearch = (e) => {
        e?.preventDefault?.();
        const trimmed = String(search || '').trim();
        lastSearchSentRef.current = trimmed.length >= 3 ? trimmed : '';
        const params = { tab: activeTab };
        if (trimmed.length >= 3) {
            params.search = trimmed;
        }
        router.get(
            route('super.super_admins.index'),
            params,
            { preserveState: true, replace: true, preserveScroll: true }
        );
    };

    const handleClearSearch = () => {
        setSearch('');
        lastSearchSentRef.current = '';
        if (filters?.search) {
            router.get(
                route('super.super_admins.index'),
                { tab: activeTab },
                { preserveState: true, replace: true, preserveScroll: true }
            );
        }
    };

    const handleTabChange = (newTab) => {
        setActiveTab(newTab);
        const trimmed = String(search || '').trim();
        const params = { tab: newTab };
        if (trimmed.length >= 3) {
            params.search = trimmed;
        }
        router.get(route('super.super_admins.index'), params, {
            preserveState: true,
            replace: true,
            preserveScroll: true,
        });
    };

    const handleToggleSuperAdminStatus = (id) => {
        router.post(route('super.super_admins.status_superadmin', id));
    };

    const handleToggleAdminStatus = (id) => {
        router.post(route('super.super_admins.status_admin', id));
    };

    const openPasswordModal = (user, targetType) => {
        setPasswordModalUser({ user, targetType });
        passwordForm.reset();
    };

    const handlePasswordSubmit = (e) => {
        e.preventDefault();
        if (!passwordModalUser) return;
        const { user, targetType } = passwordModalUser;
        const routeName = targetType === 'superadmin'
            ? route('super.super_admins.password_superadmin', user.id)
            : route('super.super_admins.password_admin', user.id);

        passwordForm.post(routeName, {
            onSuccess: () => setPasswordModalUser(null),
        });
    };

    const openRoleModal = (user, targetType) => {
        const userRoles = Array.isArray(user.assigned_roles) ? user.assigned_roles : [];
        const matchedRole = userRoles.find(r => availableRoles.some(ar => ar.slug === r));
        const currentSlug = matchedRole || (targetType === 'superadmin' ? 'super_admin' : 'admin');
        setRoleModalUser({ user, targetType });
        roleForm.setData('role_slug', currentSlug);
    };

    const handleRoleSubmit = (e) => {
        e.preventDefault();
        if (!roleModalUser) return;
        const { user, targetType } = roleModalUser;
        const routeName = targetType === 'superadmin'
            ? route('super.super_admins.role_superadmin', user.id)
            : route('super.super_admins.role_admin', user.id);

        roleForm.post(routeName, {
            onSuccess: () => setRoleModalUser(null),
        });
    };

    const defaultRoleOptions = [
        { slug: 'admin', name: 'Admin' },
        { slug: 'project_admin', name: 'Project Admin' },
        { slug: 'senior_survey_men', name: 'Senior Survey Men' },
        { slug: 'super_admin', name: 'Super Admin' },
        { slug: 'surveyor', name: 'Surveyor / Survey Man' },
        { slug: 'draft_person', name: 'Draft Person / Draft Man' },
        { slug: 'vehicle_driver', name: 'Vehicle Driver / Driver' },
        { slug: 'site_employee', name: 'Site Employee' },
    ];

    const availableRoles = constructionRoles.length > 0
        ? constructionRoles.map(r => ({ slug: r.slug, name: r.name }))
        : defaultRoleOptions;

    const pageTitle = isProjectOwner ? "Super Admin & Admin Accounts" : "Admin Accounts";
    const isSuperAdminTab = activeTab === 'superadmin' && isProjectOwner;
    const activeTargetType = isSuperAdminTab ? 'superadmin' : 'admin';
    const activeUsers = isSuperAdminTab ? displayedSuperAdmins : displayedAdmins;

    return (
        <AuthenticatedLayout title={pageTitle}>
            <Head title={pageTitle} />

            <div className="w-full space-y-5 px-2 py-3 sm:px-4 lg:px-5">
                {/* Header */}
                <div className="flex flex-col items-start justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6 md:flex-row md:items-center dark:border-slate-800 dark:bg-slate-900">
                    <div className="flex items-center gap-3.5">
                        <div className="rounded-xl bg-amber-100 p-2.5 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300">
                            <ShieldCheck className="w-6 h-6" />
                        </div>
                        <div>
                            <div className="flex flex-wrap items-center gap-2.5">
                                <h1 className="text-xl font-bold text-slate-900 dark:text-white">
                                    {isProjectOwner ? "Admin Account Management" : "Admin Management"}
                                </h1>
                                <span className="inline-flex items-center rounded-full border border-indigo-200/80 bg-indigo-50 px-2.5 py-0.5 text-xs font-semibold text-indigo-700 dark:border-indigo-500/30 dark:bg-indigo-500/15 dark:text-indigo-300">
                                    {activeUsers?.length || 0} {isSuperAdminTab ? 'Super Admins' : 'Admins'}
                                </span>
                            </div>
                            <p className="mt-0.5 text-sm text-slate-500 dark:text-slate-400">
                                {isProjectOwner
                                    ? "Manage Super Admin & Admin users, permissions and emulation."
                                    : "Manage Admin users, permissions and roles."}
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2.5">
                        <Link
                            href={route('super.role.list')}
                            className="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-slate-100 px-4 py-2.5 text-xs font-bold text-slate-800 transition-all hover:bg-slate-200 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                        >
                            <Shield className="w-4 h-4 text-indigo-600 dark:text-indigo-400" /> Role Management
                        </Link>
                        {canCreateAdmin && (
                            <button
                                onClick={() => setIsCreateModalOpen(true)}
                                className="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-indigo-600 to-indigo-700 px-4 py-2.5 text-xs font-bold text-white shadow-md transition-all hover:from-indigo-700 hover:to-indigo-800"
                            >
                                <UserPlus className="w-4 h-4" /> Create Admin Account
                            </button>
                        )}
                    </div>
                </div>

                {/* Search & Tabs */}
                <div className="flex flex-col items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs md:flex-row dark:border-slate-800 dark:bg-slate-900">
                    <div className="flex w-full items-center gap-2 rounded-xl bg-slate-100 p-1 md:w-auto dark:bg-slate-800">
                        {isProjectOwner && (
                            <button
                                onClick={() => handleTabChange('superadmin')}
                                className={`px-4 py-2 text-xs font-bold rounded-lg transition-all flex items-center gap-2 ${
                                    activeTab === 'superadmin'
                                        ? 'bg-amber-600 text-white shadow-sm'
                                        : 'text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white'
                                }`}
                            >
                                <ShieldCheck className="w-4 h-4" /> Super Admins ({displayedSuperAdmins?.length || 0})
                            </button>
                        )}
                        <button
                            onClick={() => handleTabChange('admin')}
                            className={`px-4 py-2 text-xs font-bold rounded-lg transition-all flex items-center gap-2 ${
                                activeTab === 'admin'
                                    ? 'bg-indigo-600 text-white shadow-sm'
                                    : 'text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white'
                            }`}
                        >
                            <UserCheck className="w-4 h-4" /> Admins ({displayedAdmins?.length || 0})
                        </button>
                    </div>

                    <form onSubmit={handleSearch} className="flex w-full gap-2 md:w-96">
                        <div className="relative flex-1">
                            <Search className="absolute left-3 top-2.5 w-4 h-4 text-slate-400" />
                            <input
                                type="text"
                                placeholder="Search by name, email, username, company..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="w-full rounded-xl border border-slate-200 bg-slate-50 py-2 pl-9 pr-8 text-xs text-slate-900 focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                            />
                            {search && (
                                <button
                                    type="button"
                                    onClick={handleClearSearch}
                                    className="absolute right-2.5 top-2.5 text-slate-400 hover:text-slate-600 transition-colors dark:hover:text-slate-200"
                                    title="Clear search"
                                >
                                    <X className="w-3.5 h-3.5" />
                                </button>
                            )}
                        </div>
                    </form>
                </div>

                {/* Full-Width Account Table */}
                <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm text-slate-600 dark:text-slate-300">
                            <thead className="border-b border-slate-200 bg-slate-50 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:bg-slate-950 dark:text-slate-400">
                                <tr>
                                    <th className="px-6 py-3.5">User</th>
                                    <th className="px-6 py-3.5">Company</th>
                                    <th className="px-6 py-3.5">Role</th>
                                    <th className="px-6 py-3.5">Contact</th>
                                    <th className="px-6 py-3.5">Created Date</th>
                                    <th className="px-6 py-3.5">Status</th>
                                    <th className="px-6 py-3.5 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
                                {activeUsers?.length > 0 ? (
                                    activeUsers.map((user) => (
                                        <AccountRow
                                            key={`${activeTargetType}-${user.id}`}
                                            user={user}
                                            targetType={activeTargetType}
                                            onToggleStatus={() =>
                                                activeTargetType === 'superadmin'
                                                    ? handleToggleSuperAdminStatus(user.id)
                                                    : handleToggleAdminStatus(user.id)
                                            }
                                            onOpenPasswordModal={() => openPasswordModal(user, activeTargetType)}
                                            onOpenRoleModal={() => openRoleModal(user, activeTargetType)}
                                        />
                                    ))
                                ) : (
                                    <tr>
                                        <td colSpan="7" className="px-6 py-12 text-center text-slate-400 dark:text-slate-500">
                                            {isSuperAdminTab ? 'No Super Admin accounts found.' : 'No Admin accounts found.'}
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {/* Create Admin Modal */}
            {canCreateAdmin && (
                <SuperAdminCreateModal
                    isOpen={isCreateModalOpen}
                    onClose={() => setIsCreateModalOpen(false)}
                    constructionRoles={constructionRoles}
                    isProjectOwner={isProjectOwner}
                />
            )}

            {/* Change Password Modal */}
            {passwordModalUser && (
                <div className="fixed inset-0 z-[9999] bg-slate-950/70 backdrop-blur-sm flex items-center justify-center p-4">
                    <div className="bg-white text-slate-900 rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200 space-y-5 animate-in fade-in zoom-in duration-200">
                        <div className="flex items-center justify-between border-b border-slate-100 pb-4">
                            <div className="flex items-center gap-3">
                                <div className="bg-amber-100 p-2.5 rounded-xl text-amber-800">
                                    <Key className="w-6 h-6" />
                                </div>
                                <div>
                                    <h3 className="text-lg font-bold text-slate-900">Change Password</h3>
                                    <p className="text-xs text-slate-500">Update password for {passwordModalUser.user.name}</p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setPasswordModalUser(null)}
                                className="text-slate-400 hover:text-slate-600 text-sm font-bold p-1 rounded-lg hover:bg-slate-100"
                            >
                                ✕
                            </button>
                        </div>

                        <form onSubmit={handlePasswordSubmit} className="space-y-4">
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 mb-1">New Password *</label>
                                <input
                                    type="password"
                                    required
                                    value={passwordForm.data.password}
                                    onChange={(e) => passwordForm.setData('password', e.target.value)}
                                    placeholder="Enter new password"
                                    className="w-full px-3 py-2 text-xs text-slate-900 bg-white border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600"
                                />
                                {passwordForm.errors.password && <p className="text-xs text-rose-500 mt-1">{passwordForm.errors.password}</p>}
                            </div>

                            <div>
                                <label className="block text-xs font-semibold text-slate-700 mb-1">Confirm New Password *</label>
                                <input
                                    type="password"
                                    required
                                    value={passwordForm.data.password_confirmation}
                                    onChange={(e) => passwordForm.setData('password_confirmation', e.target.value)}
                                    placeholder="Confirm new password"
                                    className="w-full px-3 py-2 text-xs text-slate-900 bg-white border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600"
                                />
                            </div>

                            <div className="flex items-center justify-end gap-3 pt-4 border-t border-slate-100">
                                <button
                                    type="button"
                                    onClick={() => setPasswordModalUser(null)}
                                    className="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800 bg-slate-100 rounded-xl"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    disabled={passwordForm.processing}
                                    className="px-5 py-2 text-xs font-bold text-white rounded-xl shadow-md bg-indigo-600 hover:bg-indigo-700 transition-all"
                                >
                                    {passwordForm.processing ? 'Updating...' : 'Update Password'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* Change Role Modal */}
            {roleModalUser && (
                <div className="fixed inset-0 z-[9999] bg-slate-950/70 backdrop-blur-sm flex items-center justify-center p-4">
                    <div className="bg-white text-slate-900 rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200 space-y-5 animate-in fade-in zoom-in duration-200">
                        <div className="flex items-center justify-between border-b border-slate-100 pb-4">
                            <div className="flex items-center gap-3">
                                <div className="bg-indigo-100 p-2.5 rounded-xl text-indigo-800">
                                    <Shield className="w-6 h-6" />
                                </div>
                                <div>
                                    <h3 className="text-lg font-bold text-slate-900">Change Role</h3>
                                    <p className="text-xs text-slate-500">Assign new role to {roleModalUser.user.name}</p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setRoleModalUser(null)}
                                className="text-slate-400 hover:text-slate-600 text-sm font-bold p-1 rounded-lg hover:bg-slate-100"
                            >
                                ✕
                            </button>
                        </div>

                        <form onSubmit={handleRoleSubmit} className="space-y-4">
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 mb-1">Select Role *</label>
                                <select
                                    value={roleForm.data.role_slug}
                                    onChange={(e) => roleForm.setData('role_slug', e.target.value)}
                                    className="w-full px-3 py-2 text-xs text-slate-900 bg-white border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-medium"
                                >
                                    {availableRoles.map((role) => (
                                        <option key={role.slug} value={role.slug}>
                                            {role.name}
                                        </option>
                                    ))}
                                </select>
                                {roleForm.errors.role_slug && <p className="text-xs text-rose-500 mt-1">{roleForm.errors.role_slug}</p>}
                            </div>

                            <div className="flex items-center justify-end gap-3 pt-4 border-t border-slate-100">
                                <button
                                    type="button"
                                    onClick={() => setRoleModalUser(null)}
                                    className="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800 bg-slate-100 rounded-xl"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    disabled={roleForm.processing}
                                    className="px-5 py-2 text-xs font-bold text-white rounded-xl shadow-md bg-indigo-600 hover:bg-indigo-700 transition-all"
                                >
                                    {roleForm.processing ? 'Updating...' : 'Assign Role'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </AuthenticatedLayout>
    );
}

/**
 * Shared Super Admin / Admin account table row with dark-mode support and safe avatar URL normalization.
 */
function AccountRow({ user, targetType, onToggleStatus, onOpenPasswordModal, onOpenRoleModal }) {
    const isSuperAdmin = targetType === 'superadmin';
    const roleLabel = isSuperAdmin
        ? user.role_name || (user.roles?.[0] ? user.roles[0].replace(/_/g, ' ').replace(/\b\w/g, (l) => l.toUpperCase()) : 'Super Admin')
        : (user.assigned_role_names?.[0] && user.assigned_role_names[0] !== 'Member')
            ? user.assigned_role_names[0]
            : 'Admin';
    const createdDate = isSuperAdmin
        ? (user.received_at || '--')
        : (user.created_at ? new Date(user.created_at).toLocaleDateString() : '--');
    const avatarSrc = toSafePublicUrl(user.profile_photo_url) || '/images/profileimg.png';
    const isActive = Number(user.status) === 1;
    const companyName = user.company?.name || user.company_name;

    return (
        <tr className="transition-colors hover:bg-slate-50/80 dark:hover:bg-slate-800/40">
            <td className="px-6 py-4">
                <div className="flex items-center gap-3">
                    <img
                        src={avatarSrc}
                        alt={user.name}
                        className={`h-9 w-9 rounded-full border object-cover ${
                            isSuperAdmin ? 'border-amber-200 dark:border-amber-700' : 'border-indigo-200 dark:border-indigo-700'
                        }`}
                    />
                    <div className="min-w-0">
                        <div className="font-semibold text-slate-900 dark:text-white">{user.name}</div>
                        <div className="text-xs text-slate-400 dark:text-slate-500">
                            @{user.username || (isSuperAdmin ? 'superadmin' : 'admin')}
                        </div>
                    </div>
                </div>
            </td>
            <td className="px-6 py-4">
                {companyName ? (
                    <div>
                        <div className="flex items-center gap-1.5 text-xs font-semibold text-slate-900 dark:text-slate-100">
                            <Building className={`h-3.5 w-3.5 shrink-0 ${isSuperAdmin ? 'text-amber-600' : 'text-indigo-600 dark:text-indigo-400'}`} />
                            <span>{companyName}</span>
                        </div>
                        {user.company?.legal_name ? (
                            <div className="text-[11px] text-slate-500 dark:text-slate-400">{user.company.legal_name}</div>
                        ) : null}
                    </div>
                ) : (
                    <span className="text-xs italic text-slate-400 dark:text-slate-500">No Company</span>
                )}
            </td>
            <td className="px-6 py-4 whitespace-nowrap">
                <button
                    type="button"
                    onClick={onOpenRoleModal}
                    title="Click to Change Role"
                    className={`group inline-flex cursor-pointer items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-bold transition-all ${
                        isSuperAdmin
                            ? 'border-amber-300 bg-amber-100 text-amber-800 hover:bg-amber-200 dark:border-amber-600/40 dark:bg-amber-500/20 dark:text-amber-200'
                            : 'border-indigo-300 bg-indigo-100 text-indigo-800 hover:bg-indigo-200 dark:border-indigo-600/40 dark:bg-indigo-500/20 dark:text-indigo-200'
                    }`}
                >
                    {isSuperAdmin ? (
                        <ShieldCheck className="h-3.5 w-3.5 text-amber-700 dark:text-amber-300" />
                    ) : (
                        <UserCheck className="h-3.5 w-3.5 text-indigo-700 dark:text-indigo-300" />
                    )}
                    <span>{roleLabel}</span>
                    <Edit3 className="h-3 w-3 opacity-60 group-hover:opacity-100" />
                </button>
            </td>
            <td className="px-6 py-4 text-xs">
                <div className="flex items-center gap-1.5 text-slate-700 dark:text-slate-200">
                    <Mail className="h-3.5 w-3.5 shrink-0 text-slate-400" /> {user.email}
                </div>
                {user.phone ? (
                    <div className="mt-0.5 flex items-center gap-1.5 text-slate-500 dark:text-slate-400">
                        <Phone className="h-3.5 w-3.5 shrink-0 text-slate-400" /> {user.phone}
                    </div>
                ) : null}
            </td>
            <td className="px-6 py-4 whitespace-nowrap text-xs text-slate-500 dark:text-slate-400">
                {createdDate}
            </td>
            <td className="px-6 py-4 whitespace-nowrap">
                <button
                    type="button"
                    onClick={onToggleStatus}
                    className={`inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-xs font-semibold ${
                        isActive
                            ? 'border-emerald-200 bg-emerald-100 text-emerald-800 dark:border-emerald-700/50 dark:bg-emerald-500/20 dark:text-emerald-300'
                            : 'border-rose-200 bg-rose-100 text-rose-800 dark:border-rose-700/50 dark:bg-rose-500/20 dark:text-rose-300'
                    }`}
                >
                    {isActive ? <Check className="h-3 w-3" /> : <UserX className="h-3 w-3" />}
                    {isActive ? 'Active' : 'Inactive'}
                </button>
            </td>
            <td className="px-6 py-4 text-right whitespace-nowrap">
                <div className="flex items-center justify-end gap-2">
                    <button
                        type="button"
                        onClick={onOpenPasswordModal}
                        title="Change Password"
                        className="rounded-lg border border-slate-200 bg-slate-100 p-1.5 text-slate-600 transition-colors hover:bg-slate-200 hover:text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700"
                    >
                        <Key className="h-3.5 w-3.5" />
                    </button>

                    <button
                        type="button"
                        onClick={onOpenRoleModal}
                        title="Change Role"
                        className="rounded-lg border border-indigo-200 bg-indigo-50 p-1.5 text-indigo-600 transition-colors hover:bg-indigo-100 dark:border-indigo-700/50 dark:bg-indigo-500/15 dark:text-indigo-300 dark:hover:bg-indigo-500/25"
                    >
                        <Shield className="h-3.5 w-3.5" />
                    </button>

                    <EmulateUserButton targetType={targetType} targetId={user.id} userName={user.name} />
                </div>
            </td>
        </tr>
    );
}

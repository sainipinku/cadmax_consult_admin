import React, { useMemo, useState } from "react";
import { Head, Link, router, useForm } from "@inertiajs/react";
import AuthenticatedLayout from "../Layouts/AuthenticatedLayout";
import EmulateUserButton from "@/Components/EmulateUserButton";
import { Building2, Check, Edit3, Key, Mail, Phone, Search, Shield, ShieldCheck, UserPlus, Users, UserX, X } from "lucide-react";
import { toSafePublicUrl } from "@/lib/constructionDocuments";

export default function SeniorSurveyorIndex({ seniorSurveyors = [], company, companies = [], isProjectOwner = false, filters }) {
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const [search, setSearch] = useState(filters?.search || "");
    const [companyFilter, setCompanyFilter] = useState(filters?.company_id ? String(filters.company_id) : "");
    const form = useForm({
        company_id: "",
        name: "",
        email: "",
        phone: "",
        role: "Senior Surveyor / Survey Man",
        password: "",
        password_confirmation: "",
    });

    const filtered = useMemo(() => {
        const term = search.trim().toLowerCase();
        return seniorSurveyors.filter((user) => {
            if (companyFilter) {
                const userCompanyId = String(user.resolved_company_id || user.company?.id || "");
                if (userCompanyId !== String(companyFilter)) {
                    return false;
                }
            }
            if (!term) return true;
            const userCompanyName = user.resolved_company_name || user.company?.name || user.company_name || "";
            return [user.name, user.email, user.username, userCompanyName]
                .some((value) => String(value || "").toLowerCase().includes(term));
        });
    }, [seniorSurveyors, search, companyFilter]);

    const openCreate = () => {
        setEditing(null);
        form.clearErrors();
        form.setData({
            company_id: isProjectOwner
                ? (companies.length === 1 ? String(companies[0].id) : "")
                : (company?.id ? String(company.id) : ""),
            name: "",
            email: "",
            phone: "",
            role: "Senior Surveyor / Survey Man",
            password: "",
            password_confirmation: "",
        });
        setModalOpen(true);
    };

    const openEdit = (user) => {
        setEditing(user);
        form.clearErrors();
        form.setData({
            company_id: String(user.resolved_company_id || user.company?.id || company?.id || ""),
            name: user.name || "",
            email: user.email || "",
            phone: user.phone || "",
            role: "Senior Surveyor / Survey Man",
            password: "",
            password_confirmation: "",
        });
        setModalOpen(true);
    };

    const submit = (event) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => setModalOpen(false) };
        if (editing) form.put(route("super.hod_department.senior.update", editing.id), options);
        else form.post(route("super.hod_department.senior.store"), options);
    };

    return (
        <AuthenticatedLayout>
            <Head title="Senior Surveyor / Survey Man Management"/>
            <div className="space-y-5 p-4 md:p-6">
                <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-3">
                            <div className="rounded-xl bg-indigo-50 p-2.5 text-indigo-600 dark:bg-indigo-500/20 dark:text-indigo-300"><ShieldCheck size={22}/></div>
                            <div>
                                <h1 className="text-xl font-bold text-slate-900 dark:text-white">Senior Surveyor / Survey Man Management</h1>
                                <p className="text-sm text-slate-500 dark:text-slate-400">Manage Senior Surveyor / Survey Man accounts and roles.</p>
                            </div>
                        </div>
                        <div className="flex gap-2">
                            <Link href={route("super.role.list")} className="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-200 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"><Shield size={16}/>Role Management</Link>
                            <button onClick={openCreate} className="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-indigo-700 dark:hover:bg-indigo-500"><UserPlus size={16}/>Create Senior Surveyor</button>
                        </div>
                    </div>
                </div>

                <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-4 dark:border-slate-800">
                        <div className="flex items-center gap-2 rounded-lg bg-indigo-600 px-3 py-2 text-sm font-semibold text-white tabular-nums"><Users size={16}/>Senior Surveyors ({filtered.length})</div>
                        <div className="flex flex-wrap items-center gap-2">
                            {isProjectOwner && companies.length > 0 && (
                                <select
                                    value={companyFilter}
                                    onChange={(event) => setCompanyFilter(event.target.value)}
                                    className="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-medium text-slate-700 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                                >
                                    <option value="">All Companies</option>
                                    {companies.map((comp) => (
                                        <option key={comp.id} value={String(comp.id)}>{comp.name}</option>
                                    ))}
                                </select>
                            )}
                            <div className="relative">
                                <Search size={16} className="absolute left-3 top-2.5 text-slate-400 dark:text-slate-500"/>
                                <input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Search by name or email" className="w-full rounded-xl border border-slate-200 bg-slate-50 py-2 pl-9 pr-3 text-xs text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:placeholder:text-slate-500"/>
                            </div>
                        </div>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm text-slate-600 dark:text-slate-300">
                            <thead className="border-b border-slate-200 bg-slate-50 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:bg-slate-950 dark:text-slate-400">
                                <tr>{["User","Company","Role","Contact","Created Date","Status","Actions"].map((heading)=><th key={heading} className={`px-6 py-3.5 ${heading === "Actions" ? "text-right" : ""}`}>{heading}</th>)}</tr>
                            </thead>
                            <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
                                {filtered.map((user) => {
                                    const active = Number(user.status) === 1;
                                    const displayCompanyName = user.resolved_company_name || user.company?.name || user.company_name || company?.name || "-";
                                    return (
                                        <tr key={user.id} className="transition-colors hover:bg-slate-50/80 dark:hover:bg-slate-800/40">
                                            <td className="px-6 py-4">
                                                <div className="flex items-center gap-3">
                                                    <img src={toSafePublicUrl(user.profile_photo_url) || "/images/profileimg.png"} alt={user.name} className="h-9 w-9 rounded-full border border-indigo-200 object-cover dark:border-indigo-700/60"/>
                                                    <div><div className="font-semibold text-slate-900 dark:text-white">{user.name}</div><div className="text-xs text-slate-400 dark:text-slate-500">@{user.username}</div></div>
                                                </div>
                                            </td>
                                            <td className="px-6 py-4"><div className="flex items-center gap-1.5 text-xs font-semibold text-slate-900 dark:text-slate-100"><Building2 className="h-3.5 w-3.5 text-indigo-600 dark:text-indigo-400"/>{displayCompanyName}</div></td>
                                            <td className="px-6 py-4"><span className="inline-flex items-center gap-1.5 rounded-full border border-indigo-300 bg-indigo-100 px-2.5 py-1 text-xs font-bold text-indigo-800 dark:border-indigo-500/40 dark:bg-indigo-500/20 dark:text-indigo-200"><ShieldCheck className="h-3.5 w-3.5"/>Senior Surveyor / Survey Man</span></td>
                                            <td className="px-6 py-4 text-xs"><div className="flex items-center gap-1.5 text-slate-700 dark:text-slate-200"><Mail className="h-3.5 w-3.5 text-slate-400 dark:text-slate-500"/>{user.email}</div>{user.phone && <div className="mt-0.5 flex items-center gap-1.5 text-slate-500 dark:text-slate-400"><Phone className="h-3.5 w-3.5 text-slate-400 dark:text-slate-500"/>{user.phone}</div>}</td>
                                            <td className="px-6 py-4 whitespace-nowrap text-xs tabular-nums text-slate-500 dark:text-slate-400">{user.created_at ? new Date(user.created_at).toLocaleDateString() : "-"}</td>
                                            <td className="px-6 py-4 whitespace-nowrap">
                                                <button onClick={() => router.post(route("super.hod_department.senior.status", user.id))} className={`inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-xs font-semibold transition-colors ${active ? "border-emerald-200 bg-emerald-100 text-emerald-800 hover:bg-emerald-200/70 dark:border-emerald-700/50 dark:bg-emerald-500/20 dark:text-emerald-300 dark:hover:bg-emerald-500/30" : "border-rose-200 bg-rose-100 text-rose-800 hover:bg-rose-200/70 dark:border-rose-700/50 dark:bg-rose-500/20 dark:text-rose-300 dark:hover:bg-rose-500/30"}`}>
                                                    {active ? <Check className="h-3 w-3"/> : <UserX className="h-3 w-3"/>}{active ? "Active" : "Inactive"}
                                                </button>
                                            </td>
                                            <td className="px-6 py-4 text-right whitespace-nowrap">
                                                <div className="flex items-center justify-end gap-2">
                                                    <button onClick={() => openEdit(user)} title="Edit" className="rounded-lg border border-slate-200 bg-slate-100 p-1.5 text-slate-600 transition-colors hover:bg-slate-200 hover:text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700 dark:hover:text-white"><Edit3 className="h-3.5 w-3.5"/></button>
                                                    <button onClick={() => router.post(route("super.hod_department.senior.status", user.id))} title="Change Status" className="rounded-lg border border-slate-200 bg-slate-100 p-1.5 text-slate-600 transition-colors hover:bg-slate-200 hover:text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700 dark:hover:text-white"><Key className="h-3.5 w-3.5"/></button>
                                                    <button onClick={() => { if (window.confirm("Remove this Senior Surveyor?")) router.delete(route("super.hod_department.senior.remove", user.id)); }} title="Remove" className="rounded-lg border border-rose-200 bg-rose-50 p-1.5 text-rose-600 transition-colors hover:bg-rose-100 dark:border-rose-500/30 dark:bg-rose-500/15 dark:text-rose-300 dark:hover:bg-rose-500/25"><X className="h-3.5 w-3.5"/></button>
                                                    <EmulateUserButton targetType="admin" targetId={user.id} userName={user.name} />
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })}
                                {filtered.length === 0 && <tr><td colSpan={7} className="px-6 py-12 text-center text-slate-400 dark:text-slate-500">No Senior Surveyor / Survey Man accounts found.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {modalOpen && (
                <div className="fixed inset-0 z-[9999] flex items-center justify-center bg-slate-950/70 p-4 backdrop-blur-sm">
                    <div className="w-full max-w-2xl rounded-2xl border border-slate-200 bg-white p-6 text-slate-900 shadow-2xl dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
                        <div className="flex items-center justify-between border-b border-slate-200 pb-4 dark:border-slate-800">
                            <div><h3 className="text-lg font-bold text-slate-900 dark:text-white">{editing ? "Edit Senior Surveyor" : "Create Senior Surveyor"}</h3><p className="text-xs text-slate-500 dark:text-slate-400">Account role is fixed to Senior Surveyor / Survey Man.</p></div>
                            <button onClick={() => setModalOpen(false)} className="rounded-lg p-1 text-slate-400 transition-colors hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200"><X size={18}/></button>
                        </div>
                        <form onSubmit={submit} className="mt-5 space-y-4">
                            <div className="grid gap-3 md:grid-cols-2">
                                {isProjectOwner && !editing && (
                                    <label className="text-xs font-semibold text-slate-700 dark:text-slate-300 md:col-span-2">
                                        Company *
                                        <select
                                            required
                                            value={form.data.company_id}
                                            onChange={(event) => form.setData("company_id", event.target.value)}
                                            className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                        >
                                            <option value="">Select Company</option>
                                            {companies.map((comp) => (
                                                <option key={comp.id} value={String(comp.id)}>{comp.name}</option>
                                            ))}
                                        </select>
                                        {form.errors.company_id && <p className="mt-1 text-[11px] font-medium text-rose-600 dark:text-rose-400">{form.errors.company_id}</p>}
                                    </label>
                                )}
                                {isProjectOwner && editing && (
                                    <label className="text-xs font-semibold text-slate-700 dark:text-slate-300 md:col-span-2">
                                        Company
                                        <input
                                            readOnly
                                            value={editing.resolved_company_name || editing.company?.name || editing.company_name || "-"}
                                            className="mt-1 w-full cursor-not-allowed rounded-lg border border-slate-200 bg-slate-100 px-3 py-2 font-semibold text-slate-700 dark:border-slate-700 dark:bg-slate-800/80 dark:text-slate-300"
                                        />
                                    </label>
                                )}
                                {[["name","Full Name *","text"],["email","Email Address *","email"],["phone","Phone Number (10 digits)","tel"]].map(([field,label,type])=>(
                                    <label key={field} className="text-xs font-semibold text-slate-700 dark:text-slate-300">
                                        {label}
                                        <input type={type} required={label.includes("*")} value={form.data[field]} onChange={(event)=>form.setData(field,event.target.value)} className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:placeholder:text-slate-500"/>
                                        {form.errors[field] && <p className="mt-1 text-[11px] font-medium text-rose-600 dark:text-rose-400">{form.errors[field]}</p>}
                                    </label>
                                ))}
                                <label className="text-xs font-semibold text-slate-700 dark:text-slate-300">
                                    Assign Role
                                    <input
                                        readOnly
                                        value={form.data.role}
                                        className="mt-1 w-full cursor-not-allowed rounded-lg border border-slate-200 bg-slate-100 px-3 py-2 font-semibold text-slate-700 dark:border-slate-700 dark:bg-slate-800/80 dark:text-slate-300"
                                    />
                                </label>
                                <label className="text-xs font-semibold text-slate-700 dark:text-slate-300">
                                    {editing ? "New Password" : "Password *"}
                                    <input type="password" required={!editing} value={form.data.password} onChange={(event)=>form.setData("password",event.target.value)} className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:placeholder:text-slate-500"/>
                                    {form.errors.password && <p className="mt-1 text-[11px] font-medium text-rose-600 dark:text-rose-400">{form.errors.password}</p>}
                                </label>
                                <label className="text-xs font-semibold text-slate-700 dark:text-slate-300">
                                    {editing ? "Confirm New Password" : "Confirm Password *"}
                                    <input type="password" required={!editing} value={form.data.password_confirmation} onChange={(event)=>form.setData("password_confirmation",event.target.value)} className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:placeholder:text-slate-500"/>
                                </label>
                            </div>
                            <div className="flex justify-end gap-3 border-t border-slate-200 pt-4 dark:border-slate-800">
                                <button type="button" onClick={() => setModalOpen(false)} className="rounded-lg border border-slate-200 bg-slate-100 px-4 py-2 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-200 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">Cancel</button>
                                <button disabled={form.processing} className="rounded-lg bg-indigo-600 px-4 py-2 text-xs font-bold text-white transition-colors hover:bg-indigo-700 disabled:opacity-60 dark:hover:bg-indigo-500">{editing ? "Update Senior Surveyor" : "Create Senior Surveyor"}</button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </AuthenticatedLayout>
    );
}

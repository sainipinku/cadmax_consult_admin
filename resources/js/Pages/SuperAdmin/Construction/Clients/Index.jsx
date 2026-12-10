import ConstructionShell from "@/Pages/Construction/Components/ConstructionShell";
import EmptyState from "@/Pages/Construction/Components/EmptyState";
import SectionCard from "@/Pages/Construction/Components/SectionCard";
import StatCard from "@/Pages/Construction/Components/StatCard";
import StatusBadge from "@/Pages/Construction/Components/StatusBadge";
import Modal from "@/Components/Modal";
import DeleteActionButton from "@/Components/DeleteActionButton";
import { useForm, router } from "@inertiajs/react";
import { useState, useEffect } from "react";
import { FaTimes } from "react-icons/fa";

const emptyClientForm = {
    company_id: "",
    client_type: "individual",
    name: "",
    email: "",
    phone: "",
    alternate_phone: "",
    gst_number: "",
    billing_address: "",
    site_address: "",
    notes: "",
    status: "active",
};

export default function ClientsIndex({ clients = [], companies = [], is_project_owner = false, user_company_id = null, variant = "super" }) {
    const clientRouteBase = variant === "admin" ? "admin.construction.clients" : "super.construction.clients";
    const isProjectOwner = Boolean(is_project_owner);
    const queryCompanyId = typeof window !== "undefined"
        ? new URLSearchParams(window.location.search).get("company_id")
        : null;
    const effectiveCompanyId = user_company_id ? String(user_company_id) : null;
    const defaultCompanyId = queryCompanyId && companies.some((c) => String(c.id) === String(queryCompanyId))
        ? String(queryCompanyId)
        : ((!isProjectOwner && effectiveCompanyId)
            ? effectiveCompanyId
            : (companies[0]?.id ? String(companies[0].id) : ""));

    const [editingClient, setEditingClient] = useState(null);

    const form = useForm({
        company_id: defaultCompanyId,
        client_type: "individual",
        name: "",
        email: "",
        phone: "",
        alternate_phone: "",
        gst_number: "",
        billing_address: "",
        site_address: "",
        notes: "",
        status: "active",
    });

    const editForm = useForm(emptyClientForm);

    useEffect(() => {
        if (queryCompanyId && companies.some((c) => String(c.id) === String(queryCompanyId))) {
            form.setData("company_id", String(queryCompanyId));
        } else if (!isProjectOwner && effectiveCompanyId && String(form.data.company_id) !== String(effectiveCompanyId)) {
            form.setData("company_id", String(effectiveCompanyId));
        }
    }, [isProjectOwner, effectiveCompanyId, queryCompanyId]);

    const openEditModal = (client) => {
        editForm.clearErrors();
        editForm.setData({
            company_id: client.company_id ? String(client.company_id) : defaultCompanyId,
            client_type: client.client_type || "individual",
            name: client.name || "",
            email: client.email || "",
            phone: client.phone || "",
            alternate_phone: client.alternate_phone || "",
            gst_number: client.gst_number || "",
            billing_address: client.billing_address || "",
            site_address: client.site_address || "",
            notes: client.notes || "",
            status: client.status || "active",
        });
        setEditingClient(client);
    };

    const closeEditModal = () => {
        editForm.clearErrors();
        editForm.reset();
        setEditingClient(null);
    };

    const submitCreate = (e) => {
        e.preventDefault();
        if (!validateClientForm(form)) {
            return;
        }
        form.post(route(`${clientRouteBase}.store`), {
            preserveScroll: true,
            onSuccess: () => form.reset("name", "email", "phone", "alternate_phone", "gst_number", "billing_address", "site_address", "notes"),
        });
    };

    const submitEdit = (e) => {
        e.preventDefault();
        if (!validateClientForm(editForm)) {
            return;
        }
        editForm.put(route(`${clientRouteBase}.update`, editingClient.id), {
            preserveScroll: true,
            onSuccess: () => closeEditModal(),
        });
    };

    const handleToggleStatus = (client) => {
        const nextStatus = client.status === "active" ? "inactive" : "active";
        const actionLabel = client.status === "active" ? "deactivate" : "activate";
        if (confirm(`Are you sure you want to ${actionLabel} client "${client.name}"?`)) {
            router.post(
                route(`${clientRouteBase}.status`, client.id),
                { status: nextStatus },
                { preserveScroll: true }
            );
        }
    };

    const handleDeleteClient = (client) => {
        if (client.projects_count && client.projects_count > 0) {
            alert(`Cannot delete client "${client.name}" because it is linked to ${client.projects_count} project(s). Please remove or reassign associated projects first.`);
            return;
        }
        if (confirm(`Are you sure you want to delete client "${client.name}"? This action cannot be undone.`)) {
            router.delete(route(`${clientRouteBase}.destroy`, client.id), {
                preserveScroll: true,
                onError: (errs) => {
                    if (typeof window !== "undefined" && typeof window.alert === "function") {
                        window.alert(Object.values(errs).find(Boolean) || "Failed to delete client.");
                    }
                },
            });
        }
    };

    return (
        <ConstructionShell title="Clients" description="Register every client under a company before project creation begins." variant={variant}>
            <div className="grid items-stretch gap-4 md:grid-cols-2 xl:grid-cols-4">
                <StatCard label="Clients" value={clients.length} />
                <StatCard label="Active" value={clients.filter((client) => client.status === "active").length} />
                <StatCard label="Company Clients" value={clients.filter((client) => client.client_type === "company").length} />
                <StatCard label="Government Clients" value={clients.filter((client) => client.client_type === "government").length} />
            </div>

            <div className="grid items-start gap-6 xl:grid-cols-[400px,1fr] 2xl:grid-cols-[420px,1fr]">
                <SectionCard title="Add Client" description="Create client records with company mapping, contact information, and billing/site details.">
                    <form onSubmit={submitCreate} noValidate className="space-y-4">
                        <ClientFormFields
                            form={form}
                            companies={companies}
                            isCompanyDisabled={!isProjectOwner && Boolean(effectiveCompanyId)}
                            companyBadge={!isProjectOwner && effectiveCompanyId ? "(Locked)" : null}
                            isEdit={false}
                        />
                        <button type="submit" disabled={form.processing} className="w-full rounded-xl bg-emerald-600 px-4 py-3 text-sm font-semibold text-white shadow-xs transition hover:bg-emerald-500 disabled:opacity-60 cursor-pointer">
                            {form.processing ? "Saving..." : "Create Client"}
                        </button>
                    </form>
                </SectionCard>

                <SectionCard title="Client Register" description="All registered clients available for project creation.">
                    {clients.length ? (
                        <div className="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-sm text-slate-700 dark:text-slate-300">
                                    <thead className="border-b border-slate-200 bg-slate-50 dark:border-slate-800 dark:bg-slate-900">
                                        <tr>
                                            {[
                                                { key: "client", label: "Client", align: "text-left" },
                                                { key: "company", label: "Company", align: "text-left" },
                                                { key: "contact", label: "Phone & Contact", align: "text-left" },
                                                { key: "status", label: "Status", align: "text-left" },
                                                { key: "actions", label: "Actions", align: "text-right" },
                                            ].map((col) => (
                                                <th
                                                    key={col.key}
                                                    className={`px-4 py-3 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 !bg-transparent !border-0 !rounded-none ${col.align}`}
                                                >
                                                    {col.label}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-200 bg-white dark:divide-slate-800 dark:bg-slate-950">
                                        {clients.map((client) => (
                                            <tr key={client.id} className="transition-colors hover:bg-slate-50/80 dark:hover:bg-slate-900/50">
                                                <td className="px-4 py-3.5 !border-b-0">
                                                    <div className="font-semibold text-slate-900 dark:text-white">{client.name}</div>
                                                    <div className="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400">
                                                        <span>{client.client_code}</span>
                                                        {client.client_type && (
                                                            <span className="inline-flex items-center rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-medium capitalize text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                                                {client.client_type}
                                                            </span>
                                                        )}
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3.5 text-slate-600 dark:text-slate-300 !border-b-0">
                                                    {client.company?.name || "-"}
                                                </td>
                                                <td className="px-4 py-3.5 text-slate-600 dark:text-slate-300 !border-b-0">
                                                    <div className="font-medium text-slate-800 dark:text-slate-200">
                                                        {client.phone || "-"}
                                                    </div>
                                                    {(client.email || client.alternate_phone) && (
                                                        <div className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                                            {client.email || client.alternate_phone}
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3.5 !border-b-0">
                                                    <StatusBadge value={client.status} />
                                                </td>
                                                <td className="px-4 py-3.5 text-right !border-b-0">
                                                    {client.can_manage ? (
                                                        <div className="flex items-center justify-end gap-1.5 flex-wrap">
                                                            <button
                                                                type="button"
                                                                onClick={() => openEditModal(client)}
                                                                className="rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-700 transition hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700 cursor-pointer"
                                                            >
                                                                Edit
                                                            </button>

                                                            <button
                                                                type="button"
                                                                onClick={() => handleToggleStatus(client)}
                                                                className={`rounded-lg px-2.5 py-1 text-xs font-semibold transition cursor-pointer ${
                                                                    client.status === "active"
                                                                        ? "bg-amber-50 text-amber-700 hover:bg-amber-100 border border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800"
                                                                        : "bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800"
                                                                }`}
                                                                title={client.status === "active" ? "Deactivate Client" : "Activate Client"}
                                                            >
                                                                {client.status === "active" ? "Deactivate" : "Activate"}
                                                            </button>

                                                            <DeleteActionButton
                                                                resourceType="client"
                                                                resourceId={client.id}
                                                                resourceName={client.name}
                                                                onDelete={() => handleDeleteClient(client)}
                                                            />
                                                        </div>
                                                    ) : (
                                                        <span className="text-xs text-slate-400 dark:text-slate-500 italic">
                                                            View Only
                                                        </span>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    ) : (
                        <EmptyState title="No clients yet." description="Create the first client after company setup is complete." />
                    )}
                </SectionCard>
            </div>

            <Modal show={editingClient !== null} onClose={closeEditModal} maxWidth="2xl" flush={true}>
                <div className="flex items-center justify-between border-b border-slate-200 px-6 py-4 dark:border-slate-800">
                    <div>
                        <h3 className="text-lg font-semibold text-slate-900 dark:text-white">Edit Client</h3>
                        <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Update client details. Required fields are marked with *.</p>
                    </div>
                    <button
                        type="button"
                        onClick={closeEditModal}
                        aria-label="Close modal"
                        className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-800 dark:hover:text-slate-200 cursor-pointer"
                    >
                        <FaTimes className="h-3.5 w-3.5" />
                    </button>
                </div>
                <form onSubmit={submitEdit} noValidate>
                    <div className="max-h-[70vh] overflow-y-auto px-6 py-5 space-y-4">
                        <ClientFormFields
                            form={editForm}
                            companies={companies}
                            isCompanyDisabled={!isProjectOwner}
                            companyBadge={!isProjectOwner ? "(Locked)" : null}
                            isEdit={true}
                        />
                    </div>
                    <div className="flex items-center justify-end gap-2.5 border-t border-slate-200 bg-slate-50/70 px-6 py-3.5 dark:border-slate-800 dark:bg-slate-950/60">
                        <button
                            type="button"
                            onClick={closeEditModal}
                            disabled={editForm.processing}
                            className="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-100 disabled:opacity-60 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800 cursor-pointer"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={editForm.processing}
                            className="rounded-xl bg-emerald-600 px-5 py-2 text-sm font-semibold text-white transition hover:bg-emerald-500 disabled:opacity-60 cursor-pointer"
                        >
                            {editForm.processing ? "Updating..." : "Update Client"}
                        </button>
                    </div>
                </form>
            </Modal>
        </ConstructionShell>
    );
}

const CLIENT_TYPE_OPTIONS = [
    { value: "individual", label: "Individual" },
    { value: "company", label: "Company" },
    { value: "government", label: "Government" },
];

const CLIENT_STATUS_OPTIONS = [
    { value: "active", label: "Active" },
    { value: "inactive", label: "Inactive" },
];

function validateClientForm(form) {
    form.clearErrors();
    const data = form.data;
    let isValid = true;

    if (!String(data.name ?? "").trim()) {
        form.setError("name", "Client name is required.");
        isValid = false;
    }

    const phoneDigits = String(data.phone ?? "").replace(/\D/g, "");
    if (!phoneDigits) {
        form.setError("phone", "Phone number is required.");
        isValid = false;
    } else if (phoneDigits.length !== 10) {
        form.setError("phone", "Phone number must be exactly 10 digits.");
        isValid = false;
    }

    const altPhoneRaw = String(data.alternate_phone ?? "").trim();
    if (altPhoneRaw) {
        const altDigits = altPhoneRaw.replace(/\D/g, "");
        if (altDigits.length !== 10) {
            form.setError("alternate_phone", "Alternate phone must be exactly 10 digits.");
            isValid = false;
        }
    }

    const emailTrimmed = String(data.email ?? "").trim();
    if (emailTrimmed && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailTrimmed)) {
        form.setError("email", "Please enter a valid email address.");
        isValid = false;
    }

    return isValid;
}

function ClientFormFields({ form, companies, isCompanyDisabled, companyBadge, isEdit }) {
    const contactGridClass = isEdit ? "grid gap-4 md:grid-cols-2" : "space-y-4";

    return (
        <>
            {companies.length > 0 && (
                <div>
                    <FieldLabel
                        label="Company"
                        required={!isCompanyDisabled}
                        badgeText={companyBadge}
                    />
                    <select
                        value={form.data.company_id}
                        disabled={isCompanyDisabled}
                        onChange={(e) => {
                            form.setData("company_id", e.target.value);
                            form.clearErrors("company_id");
                        }}
                        className="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-white disabled:opacity-60 disabled:cursor-not-allowed disabled:bg-slate-100 dark:disabled:bg-slate-800"
                    >
                        {companies.map((c) => (
                            <option key={c.id} value={c.id}>{c.name}</option>
                        ))}
                    </select>
                    {form.errors.company_id ? <p className="mt-1 text-xs text-rose-600">{form.errors.company_id}</p> : null}
                </div>
            )}

            <SelectField
                form={form}
                name="client_type"
                label="Client Type"
                required={true}
                options={CLIENT_TYPE_OPTIONS}
            />

            <InputField
                form={form}
                name="name"
                label="Client Name"
                required={true}
                placeholder="Enter client name"
            />

            <div className={contactGridClass}>
                <InputField
                    form={form}
                    name="email"
                    label="Email"
                    type="email"
                    optional={true}
                    placeholder="client@company.com"
                />
                <InputField
                    form={form}
                    name="phone"
                    label="Phone (10 digits)"
                    required={true}
                    isNumeric={true}
                    maxLength={10}
                    placeholder="Enter 10-digit phone number"
                />
                <InputField
                    form={form}
                    name="alternate_phone"
                    label="Alternate Phone (10 digits)"
                    optional={true}
                    isNumeric={true}
                    maxLength={10}
                    placeholder="Enter 10-digit alternate phone"
                />
                <InputField
                    form={form}
                    name="gst_number"
                    label="GST Number"
                    optional={true}
                    placeholder="e.g., 22AAAAA0000A1Z5"
                />
            </div>

            <TextAreaField
                form={form}
                name="billing_address"
                label="Billing Address"
                optional={true}
                rows={3}
                placeholder="Enter billing address"
            />
            <TextAreaField
                form={form}
                name="site_address"
                label="Site Address"
                optional={true}
                rows={3}
                placeholder="Enter site address"
            />
            <TextAreaField
                form={form}
                name="notes"
                label="Notes"
                optional={true}
                rows={3}
                placeholder="Additional notes or instructions"
            />

            {isEdit && (
                <SelectField
                    form={form}
                    name="status"
                    label="Status"
                    required={true}
                    options={CLIENT_STATUS_OPTIONS}
                />
            )}
        </>
    );
}

function FieldLabel({ label, required = false, optional = false, badgeText = null }) {
    return (
        <label className="mb-1.5 flex items-center justify-between gap-2 text-sm font-medium text-slate-700 dark:text-slate-200">
            <span>
                {label}
                {required ? <span className="ml-1 font-semibold text-rose-500">*</span> : null}
            </span>
            {badgeText ? (
                <span className="text-[11px] font-normal text-slate-400 dark:text-slate-500">{badgeText}</span>
            ) : optional ? (
                <span className="inline-flex items-center rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                    Optional
                </span>
            ) : null}
        </label>
    );
}

function InputField({ form, name, label, type = "text", maxLength, isNumeric = false, placeholder = "", required = false, optional = false }) {
    const hasError = Boolean(form.errors[name]);

    const handleChange = (e) => {
        let val = e.target.value;
        if (isNumeric) {
            val = val.replace(/\D/g, "");
            if (maxLength) {
                val = val.slice(0, maxLength);
            }
        } else if (maxLength) {
            val = val.slice(0, maxLength);
        }
        form.setData(name, val);
        if (hasError) {
            form.clearErrors(name);
        }
    };

    return (
        <div>
            <FieldLabel label={label} required={required} optional={optional} />
            <input
                type={type}
                maxLength={maxLength}
                inputMode={isNumeric ? "numeric" : undefined}
                placeholder={placeholder}
                required={required}
                value={form.data[name] ?? ""}
                onChange={handleChange}
                className={`w-full rounded-xl border px-4 py-2.5 text-sm dark:bg-slate-900 dark:text-white focus:outline-none focus:ring-2 ${
                    hasError
                        ? "border-rose-400 focus:border-rose-500 focus:ring-rose-100 dark:border-rose-600 dark:focus:ring-rose-900/40"
                        : "border-slate-300 dark:border-slate-700 focus:border-emerald-500 focus:ring-emerald-100 dark:focus:border-emerald-700 dark:focus:ring-emerald-900/60"
                }`}
            />
            {form.errors[name] ? <p className="mt-1 text-xs font-medium text-rose-600">{form.errors[name]}</p> : null}
        </div>
    );
}

function TextAreaField({ form, name, label, rows = 4, required = false, optional = false, placeholder = "" }) {
    return (
        <div>
            <FieldLabel label={label} required={required} optional={optional} />
            <textarea
                rows={rows}
                placeholder={placeholder}
                value={form.data[name] ?? ""}
                onChange={(e) => {
                    form.setData(name, e.target.value);
                    if (form.errors[name]) {
                        form.clearErrors(name);
                    }
                }}
                className="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-white focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100 dark:focus:border-emerald-700 dark:focus:ring-emerald-900/60"
            />
            {form.errors[name] ? <p className="mt-1 text-xs font-medium text-rose-600">{form.errors[name]}</p> : null}
        </div>
    );
}

function SelectField({ form, name, label, options, required = false, optional = false }) {
    return (
        <div>
            <FieldLabel label={label} required={required} optional={optional} />
            <select
                value={form.data[name]}
                onChange={(e) => {
                    form.setData(name, e.target.value);
                    if (form.errors[name]) {
                        form.clearErrors(name);
                    }
                }}
                className="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-white focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100 dark:focus:border-emerald-700 dark:focus:ring-emerald-900/60"
            >
                {options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
            </select>
            {form.errors[name] ? <p className="mt-1 text-xs font-medium text-rose-600">{form.errors[name]}</p> : null}
        </div>
    );
}
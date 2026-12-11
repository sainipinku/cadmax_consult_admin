import Modal from "@/Components/Modal";
import GoogleMapLocationSection from "@/Components/GoogleMapLocationSection.jsx";
import { Link, useForm } from "@inertiajs/react";
import { useCallback, useEffect, useMemo, useState } from "react";
import { FaPlus } from "react-icons/fa";
import { route } from "ziggy-js";

export const OPEN_NEW_PROJECT_MODAL_EVENT = "tms:open-new-project-modal";

/**
 * Trigger the active SuperAdmin or Admin layout's Add Project popup modal from any page.
 */
export function openNewProjectModal() {
    if (typeof window === "undefined") return;
    window.dispatchEvent(new CustomEvent(OPEN_NEW_PROJECT_MODAL_EVENT));
}

/**
 * Manage modal open state via both global button events and optional ?create=1 URL query.
 */
export function useNewProjectModalTrigger(canCreate) {
    const [open, setOpen] = useState(false);

    useEffect(() => {
        if (typeof window === "undefined") return undefined;

        const handleOpenEvent = () => {
            if (canCreate) {
                setOpen(true);
            }
        };

        window.addEventListener(OPEN_NEW_PROJECT_MODAL_EVENT, handleOpenEvent);

        try {
            const url = new URL(window.location.href);
            const createFlag = url.searchParams.get("create") || url.searchParams.get("new");
            if (canCreate && (createFlag === "1" || createFlag === "true")) {
                setOpen(true);
                url.searchParams.delete("create");
                url.searchParams.delete("new");
                window.history.replaceState({}, "", `${url.pathname}${url.search}${url.hash}`);
            }
        } catch {
            // ignore URL parsing errors
        }

        return () => {
            window.removeEventListener(OPEN_NEW_PROJECT_MODAL_EVENT, handleOpenEvent);
        };
    }, [canCreate]);

    return [open, setOpen];
}

export function formatDateForInput(value) {
    if (!value) return "";
    const str = String(value).trim();
    if (/^\d{4}-\d{2}-\d{2}$/.test(str)) return str;
    if (str.includes("T")) return str.split("T")[0];
    if (str.includes(" ")) return str.split(" ")[0];
    try {
        const d = new Date(str);
        if (!Number.isNaN(d.getTime())) {
            const yyyy = d.getFullYear();
            const mm = String(d.getMonth() + 1).padStart(2, "0");
            const dd = String(d.getDate()).padStart(2, "0");
            return `${yyyy}-${mm}-${dd}`;
        }
    } catch {
        // fallback
    }
    return str;
}

function safeRoute(name, params = undefined, fallback = "#") {
    try {
        return params !== undefined ? route(name, params) : route(name);
    } catch {
        return fallback;
    }
}

export function ProjectInputField({
    form,
    name,
    label,
    type = "text",
    step,
    placeholder = "",
    onChange,
    extraAction,
}) {
    const rawValue = form.data[name];
    const inputValue = type === "date" ? formatDateForInput(rawValue) : rawValue ?? "";

    return (
        <div>
            <div className="mb-1 flex items-center justify-between">
                <label className="block text-[13px] font-medium text-slate-700 dark:text-slate-200">{label}</label>
                {extraAction}
            </div>
            <input
                type={type}
                step={step}
                placeholder={placeholder}
                value={inputValue}
                onChange={onChange || ((e) => form.setData(name, e.target.value))}
                className="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-[14px] dark:border-slate-700 dark:bg-slate-900 dark:text-white focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100 dark:focus:border-emerald-700 dark:focus:ring-emerald-900/60"
            />
            {form.errors[name] ? <p className="mt-1 text-xs text-rose-600">{form.errors[name]}</p> : null}
        </div>
    );
}

export function ProjectTextAreaField({ form, name, label, rows = 4, placeholder = "" }) {
    return (
        <div>
            <label className="mb-1 block text-[13px] font-medium text-slate-700 dark:text-slate-200">{label}</label>
            <textarea
                rows={rows}
                placeholder={placeholder}
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-[14px] dark:border-slate-700 dark:bg-slate-900 dark:text-white focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100 dark:focus:border-emerald-700 dark:focus:ring-emerald-900/60"
            />
            {form.errors[name] ? <p className="mt-1 text-xs text-rose-600">{form.errors[name]}</p> : null}
        </div>
    );
}

export function ProjectSelectField({ form, name, label, options, disabled = false, badge = null, helper = null }) {
    return (
        <div>
            <div className="mb-1 flex items-center justify-between">
                <label className="block text-[13px] font-medium text-slate-700 dark:text-slate-200">{label}</label>
                {badge && (
                    <span className="text-[11px] font-medium text-emerald-600 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-950/60 px-2 py-0.5 rounded border border-emerald-200 dark:border-emerald-800">
                        {badge}
                    </span>
                )}
            </div>
            <select
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
                disabled={disabled}
                className={`w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-[14px] dark:border-slate-700 dark:bg-slate-900 dark:text-white focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100 dark:focus:border-emerald-700 dark:focus:ring-emerald-900/60 ${
                    disabled
                        ? "bg-slate-100 text-slate-500 cursor-not-allowed dark:bg-slate-800/80 dark:text-slate-400 opacity-90"
                        : ""
                }`}
            >
                {options.map((option) => (
                    <option key={String(option.value)} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
            {helper ? <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">{helper}</p> : null}
            {form.errors[name] ? <p className="mt-1 text-xs text-rose-600">{form.errors[name]}</p> : null}
        </div>
    );
}

export default function NewProjectModal({
    show,
    onClose,
    routePrefix = "super.construction",
    initialCompanies = null,
    initialClients = null,
    initialUserCompanyId = undefined,
    initialNextCode = null,
}) {
    const hasPreloadedMeta = Array.isArray(initialCompanies) && Array.isArray(initialClients);

    const [companies, setCompanies] = useState(() => (hasPreloadedMeta ? initialCompanies : []));
    const [clients, setClients] = useState(() => (hasPreloadedMeta ? initialClients : []));
    const [effectiveCompanyId, setEffectiveCompanyId] = useState(() =>
        initialUserCompanyId !== undefined ? initialUserCompanyId : null
    );
    const [nextCode, setNextCode] = useState(() => initialNextCode || "PRJ-00001");
    const [loadingMeta, setLoadingMeta] = useState(false);
    const [metaError, setMetaError] = useState("");

    const form = useForm({
        company_id: "",
        client_id: "",
        project_code: "",
        name: "",
        category: "",
        description: "",
        project_address: "",
        location_name: "",
        khasra_number: "",
        site_area: "",
        scope_of_work: "",
        latitude: "",
        longitude: "",
        start_date: "",
        expected_end_date: "",
        priority: "medium",
        status: "draft",
        current_stage: "budget_pending",
        client_review_status: "pending",
        client_revision_comment: "",
    });

    const isCompanyLocked = Boolean(effectiveCompanyId);

    const loadCreateMeta = useCallback(() => {
        if (hasPreloadedMeta) {
            setCompanies(initialCompanies);
            setClients(initialClients);
            setEffectiveCompanyId(initialUserCompanyId ?? null);
            if (initialNextCode) {
                setNextCode(initialNextCode);
            }
            const nextCodeUrl = safeRoute(`${routePrefix}.projects.next-code`);
            if (nextCodeUrl && nextCodeUrl !== "#") {
                fetch(nextCodeUrl, {
                    credentials: "same-origin",
                    headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
                })
                    .then((res) => (res.ok ? res.json() : null))
                    .then((data) => {
                        if (data?.code) {
                            setNextCode(data.code);
                        }
                    })
                    .catch(() => {});
            }
            return;
        }

        const metaUrl = safeRoute(
            `${routePrefix}.projects.create-meta`,
            undefined,
            safeRoute("super.construction.projects.create-meta")
        );
        if (!metaUrl || metaUrl === "#") {
            return;
        }

        setLoadingMeta(true);
        setMetaError("");
        fetch(metaUrl, {
            credentials: "same-origin",
            headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
        })
            .then((res) => {
                if (!res.ok) {
                    throw new Error(`HTTP ${res.status}`);
                }
                return res.json();
            })
            .then((data) => {
                setCompanies(Array.isArray(data?.companies) ? data.companies : []);
                setClients(Array.isArray(data?.clients) ? data.clients : []);
                setEffectiveCompanyId(data?.user_company_id ?? null);
                if (data?.next_project_code) {
                    setNextCode(data.next_project_code);
                }
            })
            .catch(() => {
                setMetaError("Unable to load company and client options. Please retry.");
            })
            .finally(() => {
                setLoadingMeta(false);
            });
    }, [hasPreloadedMeta, initialClients, initialCompanies, initialNextCode, initialUserCompanyId, routePrefix]);

    useEffect(() => {
        if (!show) return;
        form.clearErrors();
        loadCreateMeta();
    }, [show, loadCreateMeta]);

    useEffect(() => {
        if (!show) return;
        const defaultCompanyId = effectiveCompanyId
            ? String(effectiveCompanyId)
            : companies[0]?.id
                ? String(companies[0].id)
                : "";

        if (effectiveCompanyId && String(form.data.company_id) !== String(effectiveCompanyId)) {
            form.setData("company_id", String(effectiveCompanyId));
        } else if (!form.data.company_id && defaultCompanyId) {
            form.setData("company_id", defaultCompanyId);
        }
    }, [show, effectiveCompanyId, companies, form.data.company_id]);

    const filteredClients = useMemo(
        () => clients.filter((client) => String(client.company_id) === String(form.data.company_id)),
        [clients, form.data.company_id]
    );

    useEffect(() => {
        if (!show) return;
        if (filteredClients.length > 0) {
            const hasCurrentClient = filteredClients.some((c) => String(c.id) === String(form.data.client_id));
            if (!hasCurrentClient) {
                form.setData("client_id", String(filteredClients[0].id));
            }
        } else if (form.data.client_id) {
            form.setData("client_id", "");
        }
    }, [show, filteredClients]);

    useEffect(() => {
        if (!show) return;
        const hasName = Boolean(form.data.name && form.data.name.trim().length > 0);
        const currentAutoCode = nextCode || "PRJ-00001";
        if (hasName && form.data.project_code !== currentAutoCode) {
            form.setData("project_code", currentAutoCode);
        } else if (!hasName && form.data.project_code === currentAutoCode) {
            form.setData("project_code", "");
        }
    }, [show, form.data.name, nextCode]);

    const handleClose = () => {
        form.clearErrors();
        form.reset(
            "name",
            "project_code",
            "category",
            "description",
            "project_address",
            "location_name",
            "khasra_number",
            "site_area",
            "scope_of_work",
            "latitude",
            "longitude",
            "start_date",
            "expected_end_date",
            "client_review_status",
            "client_revision_comment"
        );
        if (effectiveCompanyId) {
            form.setData("company_id", String(effectiveCompanyId));
        }
        onClose();
    };

    const addClientHref = safeRoute(
        `${routePrefix}.clients.index`,
        form.data.company_id ? { company_id: form.data.company_id } : {},
        safeRoute(
            "super.construction.clients.index",
            form.data.company_id ? { company_id: form.data.company_id } : {}
        )
    );

    const storeUrl = safeRoute(
        `${routePrefix}.projects.store`,
        undefined,
        safeRoute("super.construction.projects.store")
    );

    return (
        <Modal show={show} onClose={handleClose} maxWidth="5xl" topCloseButton={true}>
            <div className="border-b border-slate-100 px-5 py-4 dark:border-slate-800 flex items-center justify-between">
                <div className="flex items-center gap-2">
                    <div className="w-8 h-8 rounded-lg bg-emerald-600 text-white flex items-center justify-center shrink-0">
                        <FaPlus size={13} />
                    </div>
                    <div>
                        <h3 className="text-lg font-semibold text-slate-900 dark:text-white">New Project Registration</h3>
                        <p className="mt-1 text-sm text-slate-500">
                            Register the central project record and set the initial Phase 1 metadata.
                        </p>
                    </div>
                </div>
                {filteredClients.length === 0 && !loadingMeta && (
                    <div className="mr-8">
                        <Link
                            href={addClientHref}
                            onClick={onClose}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-100 transition shadow-sm dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 dark:hover:bg-emerald-900"
                        >
                            <FaPlus size={10} /> Add Client
                        </Link>
                    </div>
                )}
            </div>

            {metaError ? (
                <div className="mx-5 mt-4 flex items-center justify-between rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300">
                    <span>{metaError}</span>
                    <button
                        type="button"
                        onClick={loadCreateMeta}
                        className="rounded-lg bg-rose-600 px-3 py-1 text-xs font-semibold text-white hover:bg-rose-500"
                    >
                        Retry
                    </button>
                </div>
            ) : null}

            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(storeUrl, {
                        preserveScroll: true,
                        onSuccess: () => handleClose(),
                    });
                }}
                className="space-y-4 p-5 max-h-[82vh] overflow-y-auto"
            >
                {loadingMeta && companies.length === 0 ? (
                    <div className="py-6 text-center text-sm text-slate-500 dark:text-slate-400">
                        Loading project registration options...
                    </div>
                ) : null}

                <div className="grid gap-4 md:grid-cols-2">
                    <ProjectSelectField
                        form={form}
                        name="company_id"
                        label="Company"
                        options={
                            companies.length > 0
                                ? companies.map((company) => ({ value: company.id, label: company.name }))
                                : [{ value: "", label: "-- No companies available --" }]
                        }
                        disabled={isCompanyLocked}
                        badge={isCompanyLocked ? "Auto-linked" : null}
                        helper={isCompanyLocked ? "Locked to your company" : null}
                    />
                    <div>
                        <div className="flex items-center justify-between mb-1">
                            <label className="block text-xs font-semibold uppercase tracking-wider text-slate-700 dark:text-slate-300">
                                Client <span className="text-[11px] font-normal lowercase text-slate-400">(optional)</span>
                            </label>
                            {filteredClients.length === 0 && !loadingMeta && (
                                <Link
                                    href={addClientHref}
                                    onClick={onClose}
                                    className="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-600 hover:text-emerald-700 dark:text-emerald-400 dark:hover:text-emerald-300 hover:underline"
                                >
                                    <FaPlus size={9} /> Add Client
                                </Link>
                            )}
                        </div>
                        <ProjectSelectField
                            form={form}
                            name="client_id"
                            label=""
                            options={
                                filteredClients.length > 0
                                    ? [
                                        { value: "", label: "-- Optional: Select Client --" },
                                        ...filteredClients.map((client) => ({ value: client.id, label: client.name })),
                                    ]
                                    : [{ value: "", label: "— No clients for this company —" }]
                            }
                        />
                        {filteredClients.length === 0 && !loadingMeta && (
                            <div className="mt-1.5 flex items-center justify-between rounded-lg bg-emerald-50/70 p-2 text-xs text-emerald-700 border border-emerald-100 dark:bg-emerald-950/40 dark:border-emerald-900/50 dark:text-emerald-300">
                                <span>No clients for this company yet.</span>
                                <Link
                                    href={addClientHref}
                                    onClick={onClose}
                                    className="inline-flex items-center gap-1 rounded bg-emerald-600 px-2.5 py-1 text-[11px] font-semibold text-white shadow hover:bg-emerald-700 transition"
                                >
                                    <FaPlus size={9} /> Add Client
                                </Link>
                            </div>
                        )}
                    </div>
                </div>
                <div>
                    <ProjectInputField
                        form={form}
                        name="name"
                        label="Project Name"
                        placeholder="Enter project name"
                    />
                </div>
                <div className="grid gap-4 md:grid-cols-2">
                    <ProjectSelectField
                        form={form}
                        name="category"
                        label="Category"
                        options={[
                            { value: "", label: "-- Select category --" },
                            { value: "Residential", label: "Residential" },
                            { value: "Commercial", label: "Commercial" },
                            { value: "Road", label: "Road" },
                            { value: "Bridge", label: "Bridge" },
                            { value: "Institutional", label: "Institutional" },
                            { value: "Industrial", label: "Industrial" },
                            { value: "Renovation", label: "Renovation" },
                            { value: "Other", label: "Other" },
                        ]}
                    />
                    <ProjectSelectField
                        form={form}
                        name="priority"
                        label="Priority"
                        options={[
                            { value: "low", label: "Low" },
                            { value: "medium", label: "Medium" },
                            { value: "high", label: "High" },
                            { value: "critical", label: "Critical" },
                        ]}
                    />
                </div>
                <div className="grid gap-4 md:grid-cols-2">
                    <ProjectSelectField
                        form={form}
                        name="status"
                        label="Project Status"
                        options={[
                            { value: "draft", label: "Draft" },
                            { value: "active", label: "Active" },
                            { value: "on_hold", label: "On Hold" },
                            { value: "cancelled", label: "Cancelled" },
                            { value: "completed", label: "Completed" },
                        ]}
                    />
                    <ProjectSelectField
                        form={form}
                        name="current_stage"
                        label="Lifecycle Stage"
                        options={[
                            { value: "survey", label: "Survey" },
                            { value: "planning", label: "Planning" },
                            { value: "budget_pending", label: "Budget Pending" },
                            { value: "finishing", label: "Finishing" },
                            { value: "handover", label: "Handover" },
                            { value: "completed", label: "Completed" },
                        ]}
                    />
                </div>
                <ProjectTextAreaField form={form} name="description" label="Description" rows={3} />
                <div className="grid gap-4 md:grid-cols-2">
                    <ProjectInputField
                        form={form}
                        name="khasra_number"
                        label="Khasra Number / Land Parcel ID"
                        placeholder="e.g. 142/3, 144/1"
                    />
                    <ProjectInputField
                        form={form}
                        name="site_area"
                        label="Site Area"
                        placeholder="e.g. 2400 sq.ft / 2.5 Acres"
                    />
                </div>
                <ProjectTextAreaField
                    form={form}
                    name="scope_of_work"
                    label="Scope of Work"
                    rows={3}
                    placeholder="Enter detailed scope of work, deliverables, surveying & drafting requirements (shown & editable on Project Details)..."
                />
                <ProjectTextAreaField form={form} name="project_address" label="Project Address" rows={2} />
                <GoogleMapLocationSection
                    initialLat={form.data.latitude}
                    initialLng={form.data.longitude}
                    initialAddress={form.data.project_address}
                    initialLocationName={form.data.location_name}
                    onChange={(data) => {
                        form.setData("location_name", data.location_name);
                        form.setData("project_address", data.project_address || form.data.project_address);
                        form.setData("latitude", String(data.latitude));
                        form.setData("longitude", String(data.longitude));
                    }}
                />
                <div className="grid gap-4 md:grid-cols-2">
                    <ProjectInputField form={form} name="start_date" label="Start Date" type="date" />
                    <ProjectInputField form={form} name="expected_end_date" label="Expected End Date" type="date" />
                </div>
                <div className="grid gap-4 md:grid-cols-2">
                    <ProjectSelectField
                        form={form}
                        name="client_review_status"
                        label="Client Review Status"
                        options={[
                            { value: "pending", label: "Pending" },
                            { value: "requested", label: "Requested" },
                            { value: "approved", label: "Approved" },
                            { value: "revision_requested", label: "Revision Requested" },
                            { value: "rejected", label: "Rejected" },
                        ]}
                    />
                    <div className="hidden md:block" />
                </div>
                {form.data.client_review_status ? (
                    <ProjectTextAreaField
                        form={form}
                        name="client_revision_comment"
                        label="Client Review Notes / Revision Comment"
                        rows={2}
                    />
                ) : null}
                <div className="flex items-center justify-end gap-3 pt-2 border-t border-slate-100 dark:border-slate-800 -mx-5 px-5 mt-4 py-4 sticky bottom-0 bg-white dark:bg-slate-900/95 backdrop-blur-sm">
                    <button
                        type="button"
                        onClick={handleClose}
                        disabled={form.processing}
                        className="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:opacity-60 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 px-5 py-2.5 text-sm font-medium text-white shadow-sm hover:from-emerald-500 hover:to-teal-500 disabled:opacity-60"
                    >
                        {form.processing ? (
                            <>Saving…</>
                        ) : (
                            <>
                                <FaPlus size={13} />
                                Create Project
                            </>
                        )}
                    </button>
                </div>
            </form>
        </Modal>
    );
}

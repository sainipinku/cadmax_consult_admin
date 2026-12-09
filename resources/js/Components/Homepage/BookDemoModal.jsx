import { useState } from "react";
import { useForm } from "@inertiajs/react";
import Modal from "@/Components/Modal";
import toast from "react-hot-toast";
import { CheckCircle2, Mail, MapPin, Phone, Send, Users, X } from "lucide-react";

/**
 * Interactive demo booking modal submitting structured inquiries to the public contact.submit route.
 */
export default function BookDemoModal({ show = false, onClose }) {
    const [submitted, setSubmitted] = useState(false);

    const { data, setData, post, processing, errors, reset, clearErrors, transform } = useForm({
        name: "",
        email: "",
        phone: "",
        company_name: "",
        team_size: "11-30",
        notes: "",
        subject: "Free Demo Request - Track My Survey",
        message: "",
    });

    const handleClose = () => {
        setSubmitted(false);
        clearErrors();
        onClose?.();
    };

    const handleSubmit = (e) => {
        e.preventDefault();

        const summaryLines = [
            "Demo Request for Track My Survey",
            data.company_name ? `Company: ${data.company_name.trim()}` : null,
            data.phone ? `Phone / WhatsApp: ${data.phone.trim()}` : null,
            `Team Size: ${data.team_size}`,
            data.notes ? `Requirements: ${data.notes.trim()}` : "Requirements: Full Surveying & Admin Control Panel walkthrough",
        ].filter(Boolean);

        const subjectLine = data.company_name
            ? `Free Demo Request - Track My Survey (${data.company_name.trim()})`
            : "Free Demo Request - Track My Survey";

        transform(() => ({
            name: data.name,
            email: data.email,
            subject: subjectLine.slice(0, 250),
            message: summaryLines.join("\n"),
        }));

        post(route("contact.submit"), {
            preserveScroll: true,
            onSuccess: () => {
                setSubmitted(true);
                toast.success("Demo request submitted! Our team will contact you shortly.");
                reset("name", "email", "phone", "company_name", "notes", "message");
            },
            onError: () => {
                toast.error("Please verify your name and email address and try again.");
            },
        });
    };

    return (
        <Modal show={show} onClose={handleClose} maxWidth="lg">
            <div className="bg-white p-6 text-slate-900 dark:bg-[#071A13] dark:text-white sm:p-8">
                <div className="flex items-start justify-between gap-4 border-b border-slate-200 pb-4 dark:border-emerald-500/20">
                    <div>
                        <span className="inline-flex items-center gap-1.5 rounded-full bg-[#50B000]/15 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-[#3D8B00] dark:text-[#80D000]">
                            <MapPin size={12} />
                            Live Product Walkthrough
                        </span>
                        <h3 className="mt-2 text-xl font-extrabold tracking-tight text-[#08241C] dark:text-white">
                            Book a Free Demo
                        </h3>
                        <p className="mt-1 text-xs text-slate-500 dark:text-slate-300">
                            See how Track My Survey connects field surveyors, drivers, vehicles, Google Maps tracking, and the Admin Panel in one workspace.
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={handleClose}
                        aria-label="Close demo dialog"
                        className="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-white/10 dark:hover:text-white"
                    >
                        <X size={18} />
                    </button>
                </div>

                {submitted ? (
                    <div className="py-8 text-center">
                        <div className="mx-auto inline-flex h-14 w-14 items-center justify-center rounded-2xl bg-[#50B000]/15 text-[#50B000] dark:text-[#80D000]">
                            <CheckCircle2 size={30} />
                        </div>
                        <h4 className="mt-4 text-lg font-bold text-[#08241C] dark:text-white">
                            Your Demo Request is Confirmed
                        </h4>
                        <p className="mx-auto mt-2 max-w-md text-sm text-slate-600 dark:text-slate-300">
                            Thank you for reaching out. Our onboarding team will contact you to schedule a personalized walkthrough of the Track My Survey Admin Panel and mobile field app.
                        </p>
                        <button
                            type="button"
                            onClick={handleClose}
                            className="mt-6 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-6 py-2.5 text-sm font-semibold text-white shadow-md hover:from-[#469B00] hover:to-emerald-500"
                        >
                            Done
                        </button>
                    </div>
                ) : (
                    <form onSubmit={handleSubmit} className="mt-5 space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                                    Full Name <span className="text-rose-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    value={data.name}
                                    onChange={(e) => setData("name", e.target.value)}
                                    required
                                    placeholder="e.g. Rajesh Verma"
                                    className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 focus:border-[#50B000] focus:outline-none focus:ring-2 focus:ring-[#50B000]/20 dark:border-emerald-500/25 dark:bg-[#04120D] dark:text-white"
                                />
                                {errors.name && <p className="mt-1 text-xs text-rose-500">{errors.name}</p>}
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                                    Work Email <span className="text-rose-500">*</span>
                                </label>
                                <div className="relative mt-1">
                                    <Mail size={14} className="pointer-events-none absolute left-3 top-3.5 text-slate-400" />
                                    <input
                                        type="email"
                                        value={data.email}
                                        onChange={(e) => setData("email", e.target.value)}
                                        required
                                        placeholder="you@company.com"
                                        className="w-full rounded-xl border border-slate-300 bg-white pl-9 pr-3.5 py-2.5 text-sm text-slate-900 focus:border-[#50B000] focus:outline-none focus:ring-2 focus:ring-[#50B000]/20 dark:border-emerald-500/25 dark:bg-[#04120D] dark:text-white"
                                    />
                                </div>
                                {errors.email && <p className="mt-1 text-xs text-rose-500">{errors.email}</p>}
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-3">
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                                    Phone / WhatsApp
                                </label>
                                <div className="relative mt-1">
                                    <Phone size={14} className="pointer-events-none absolute left-3 top-3.5 text-slate-400" />
                                    <input
                                        type="text"
                                        value={data.phone}
                                        onChange={(e) => setData("phone", e.target.value)}
                                        placeholder="+91 98..."
                                        className="w-full rounded-xl border border-slate-300 bg-white pl-9 pr-3 py-2.5 text-sm text-slate-900 focus:border-[#50B000] focus:outline-none focus:ring-2 focus:ring-[#50B000]/20 dark:border-emerald-500/25 dark:bg-[#04120D] dark:text-white"
                                    />
                                </div>
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                                    Company / Firm
                                </label>
                                <input
                                    type="text"
                                    value={data.company_name}
                                    onChange={(e) => setData("company_name", e.target.value)}
                                    placeholder="Surveying Co."
                                    className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 focus:border-[#50B000] focus:outline-none focus:ring-2 focus:ring-[#50B000]/20 dark:border-emerald-500/25 dark:bg-[#04120D] dark:text-white"
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                                    Field Team Size
                                </label>
                                <div className="relative mt-1">
                                    <Users size={14} className="pointer-events-none absolute left-3 top-3.5 text-slate-400" />
                                    <select
                                        value={data.team_size}
                                        onChange={(e) => setData("team_size", e.target.value)}
                                        className="w-full rounded-xl border border-slate-300 bg-white pl-9 pr-3 py-2.5 text-sm text-slate-900 focus:border-[#50B000] focus:outline-none dark:border-emerald-500/25 dark:bg-[#04120D] dark:text-white"
                                    >
                                        <option value="1-10">1-10 staff</option>
                                        <option value="11-30">11-30 staff</option>
                                        <option value="31-75">31-75 staff</option>
                                        <option value="75+">75+ staff</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div>
                            <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                                What would you like to see in the demo?
                            </label>
                            <textarea
                                rows={3}
                                value={data.notes}
                                onChange={(e) => setData("notes", e.target.value)}
                                placeholder="e.g. Live Google Maps team tracking, multi-day survey documentation, driver/vehicle assignments, CAD approvals..."
                                className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 focus:border-[#50B000] focus:outline-none focus:ring-2 focus:ring-[#50B000]/20 dark:border-emerald-500/25 dark:bg-[#04120D] dark:text-white"
                            />
                            {errors.message && <p className="mt-1 text-xs text-rose-500">{errors.message}</p>}
                        </div>

                        <div className="flex flex-wrap items-center justify-end gap-3 border-t border-slate-200 pt-4 dark:border-emerald-500/20">
                            <button
                                type="button"
                                onClick={handleClose}
                                className="rounded-xl border border-slate-300 px-4 py-2.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 dark:border-white/15 dark:text-slate-300 dark:hover:bg-white/10"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                disabled={processing}
                                className="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-5 py-2.5 text-xs font-bold text-white shadow-lg shadow-[#50B000]/25 transition hover:from-[#469B00] hover:to-emerald-500 disabled:opacity-60"
                            >
                                <Send size={14} />
                                {processing ? "Sending Request..." : "Request Free Demo"}
                            </button>
                        </div>
                    </form>
                )}
            </div>
        </Modal>
    );
}

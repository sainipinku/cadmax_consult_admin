import { useState } from "react";
import { useForm } from "@inertiajs/react";
import { AnimatePresence, motion } from "framer-motion";
import Modal from "@/Components/Modal";
import { RollButtonContent } from "@/Components/PublicMotion";
import toast from "react-hot-toast";
import { CheckCircle2, Mail, MapPin, Phone, Send, Users, X } from "lucide-react";
import { useLanguage } from "@/Contexts/LanguageContext";

/**
 * Interactive demo booking modal submitting structured inquiries to the public contact.submit route.
 */
export default function BookDemoModal({ show = false, onClose }) {
    const [submitted, setSubmitted] = useState(false);
    const { copy } = useLanguage();
    const t = copy.bookDemoModal;

    const { data, setData, post, processing, errors, reset, clearErrors, transform } = useForm({
        name: "",
        email: "",
        phone: "",
        company_name: "",
        team_size: "11-30",
        notes: "",
        subject: t.defaultSubject,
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
            ? `${t.defaultSubject} (${data.company_name.trim()})`
            : t.defaultSubject;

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
                toast.success(t.successToast);
                reset("name", "email", "phone", "company_name", "notes", "message");
            },
            onError: () => {
                toast.error(t.errorToast);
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
                            {t.badge}
                        </span>
                        <h3 className="mt-2 text-xl font-extrabold tracking-tight text-[#08241C] dark:text-white">
                            {t.heading}
                        </h3>
                        <p className="mt-1 text-xs text-slate-500 dark:text-slate-300">
                            {t.subtitle}
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={handleClose}
                        aria-label={t.closeLabel}
                        className="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-white/10 dark:hover:text-white"
                    >
                        <X size={18} />
                    </button>
                </div>

                <AnimatePresence mode="wait">
                    {submitted ? (
                        <motion.div
                            key="demo-confirmed"
                            initial={{ opacity: 0, scale: 0.94, y: 12 }}
                            animate={{ opacity: 1, scale: 1, y: 0 }}
                            exit={{ opacity: 0, scale: 0.96, y: -8 }}
                            transition={{ duration: 0.32, ease: [0.22, 1, 0.36, 1] }}
                            className="py-8 text-center"
                        >
                            <div className="mx-auto inline-flex h-14 w-14 items-center justify-center rounded-2xl bg-[#50B000]/15 text-[#50B000] dark:text-[#80D000]">
                                <CheckCircle2 size={30} />
                            </div>
                            <h4 className="mt-4 text-lg font-bold text-[#08241C] dark:text-white">
                                {t.confirmedTitle}
                            </h4>
                            <p className="mx-auto mt-2 max-w-md text-sm text-slate-600 dark:text-slate-300">
                                {t.confirmedText}
                            </p>
                            <button
                                type="button"
                                onClick={handleClose}
                                className="mt-6 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-6 py-2.5 text-sm font-semibold text-white shadow-md hover:from-[#469B00] hover:to-emerald-500"
                            >
                                {t.done}
                            </button>
                        </motion.div>
                    ) : (
                        <motion.form
                            key="demo-form"
                            initial={{ opacity: 0, y: 8 }}
                            animate={{ opacity: 1, y: 0 }}
                            exit={{ opacity: 0, y: -8 }}
                            transition={{ duration: 0.25 }}
                            onSubmit={handleSubmit}
                            className="mt-5 space-y-4"
                        >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                                    {t.nameLabel} <span className="text-rose-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    value={data.name}
                                    onChange={(e) => setData("name", e.target.value)}
                                    required
                                    placeholder={t.namePlaceholder}
                                    className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 focus:border-[#50B000] focus:outline-none focus:ring-2 focus:ring-[#50B000]/20 dark:border-emerald-500/25 dark:bg-[#04120D] dark:text-white"
                                />
                                {errors.name && <p className="mt-1 text-xs text-rose-500">{errors.name}</p>}
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                                    {t.emailLabel} <span className="text-rose-500">*</span>
                                </label>
                                <div className="relative mt-1">
                                    <Mail size={14} className="pointer-events-none absolute left-3 top-3.5 text-slate-400" />
                                    <input
                                        type="email"
                                        value={data.email}
                                        onChange={(e) => setData("email", e.target.value)}
                                        required
                                        placeholder={t.emailPlaceholder}
                                        className="w-full rounded-xl border border-slate-300 bg-white pl-9 pr-3.5 py-2.5 text-sm text-slate-900 focus:border-[#50B000] focus:outline-none focus:ring-2 focus:ring-[#50B000]/20 dark:border-emerald-500/25 dark:bg-[#04120D] dark:text-white"
                                    />
                                </div>
                                {errors.email && <p className="mt-1 text-xs text-rose-500">{errors.email}</p>}
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-3">
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                                    {t.phoneLabel}
                                </label>
                                <div className="relative mt-1">
                                    <Phone size={14} className="pointer-events-none absolute left-3 top-3.5 text-slate-400" />
                                    <input
                                        type="text"
                                        value={data.phone}
                                        onChange={(e) => setData("phone", e.target.value)}
                                        placeholder={t.phonePlaceholder}
                                        className="w-full rounded-xl border border-slate-300 bg-white pl-9 pr-3 py-2.5 text-sm text-slate-900 focus:border-[#50B000] focus:outline-none focus:ring-2 focus:ring-[#50B000]/20 dark:border-emerald-500/25 dark:bg-[#04120D] dark:text-white"
                                    />
                                </div>
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                                    {t.companyLabel}
                                </label>
                                <input
                                    type="text"
                                    value={data.company_name}
                                    onChange={(e) => setData("company_name", e.target.value)}
                                    placeholder={t.companyPlaceholder}
                                    className="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 focus:border-[#50B000] focus:outline-none focus:ring-2 focus:ring-[#50B000]/20 dark:border-emerald-500/25 dark:bg-[#04120D] dark:text-white"
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                                    {t.teamSizeLabel}
                                </label>
                                <div className="relative mt-1">
                                    <Users size={14} className="pointer-events-none absolute left-3 top-3.5 text-slate-400" />
                                    <select
                                        value={data.team_size}
                                        onChange={(e) => setData("team_size", e.target.value)}
                                        className="w-full rounded-xl border border-slate-300 bg-white pl-9 pr-3 py-2.5 text-sm text-slate-900 focus:border-[#50B000] focus:outline-none dark:border-emerald-500/25 dark:bg-[#04120D] dark:text-white"
                                    >
                                        {t.teamSizes.map((opt) => (
                                            <option key={opt.value} value={opt.value}>{opt.label}</option>
                                        ))}
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div>
                            <label className="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                                {t.notesLabel}
                            </label>
                            <textarea
                                rows={3}
                                value={data.notes}
                                onChange={(e) => setData("notes", e.target.value)}
                                placeholder={t.notesPlaceholder}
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
                                {t.closeLabel.split(" ")[0]}
                            </button>
                            <button
                                type="submit"
                                disabled={processing}
                                className="group sr-cta-sheen inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-5 py-2.5 text-xs font-bold text-white shadow-lg shadow-[#50B000]/25 transition hover:from-[#469B00] hover:to-emerald-500 disabled:opacity-60"
                            >
                                <RollButtonContent>
                                    <Send size={14} />
                                    <span>{processing ? t.submitting : t.submit}</span>
                                </RollButtonContent>
                            </button>
                        </div>
                    </motion.form>
                )}
                </AnimatePresence>
            </div>
        </Modal>
    );
}

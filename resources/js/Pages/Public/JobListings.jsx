import { useEffect, useRef, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AnimatePresence, motion } from 'framer-motion';
import { Briefcase, ArrowRight, Clock, MapPin, DollarSign, Bookmark, BookmarkCheck } from 'lucide-react';
import { ThemeProvider, useTheme } from '@/Contexts/ThemeContext';
import { LanguageProvider, useLanguage } from '@/Contexts/LanguageContext';
import HomepageLayout from '@/Layouts/HomepageLayout';
import {
    buildJobsSchema,
    resolveSeoOrigin,
    serializeJsonLd,
} from '@/lib/seoSchema';
import {
    LivingPhotoStage,
    OpticalDepthFrame,
    PixelBarPrimitive,
    RollButtonContent,
    SplitHeading,
    Tilt3DCard,
} from '@/Components/PublicMotion';
import {
    gsap,
    prefersReducedMotion,
    registerPublicGsapPlugins,
} from '@/lib/motionConfig';

// Job Card Component
const CandidateJobCard = ({ job, onViewDetails, onApply, isDark, isAuthenticated, onSaveJob, savedJobs }) => {
    const [imageBroken, setImageBroken] = useState(false);
    const { copy, isHindi } = useLanguage();
    const t = copy.jobs;

    const getJobTypeBadge = (type) => {
        const badges = {
            'full-time': 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/35 dark:text-emerald-300',
            'full time': 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/35 dark:text-emerald-300',
            'part-time': 'bg-lime-100 text-lime-800 dark:bg-lime-900/35 dark:text-lime-300',
            'part time': 'bg-lime-100 text-lime-800 dark:bg-lime-900/35 dark:text-lime-300',
            'contract': 'bg-teal-100 text-teal-800 dark:bg-teal-900/35 dark:text-teal-300',
            'internship': 'bg-amber-100 text-amber-800 dark:bg-amber-900/35 dark:text-amber-300',
            'freelance': 'bg-purple-100 text-purple-800 dark:bg-purple-900/35 dark:text-purple-300',
            'remote': 'bg-cyan-100 text-cyan-800 dark:bg-cyan-900/35 dark:text-cyan-300',
        };
        return badges[type?.toLowerCase()] || 'bg-slate-100 text-slate-800 dark:bg-emerald-950/60 dark:text-slate-300';
    };

    const formatDate = (dateString) => {
        if (!dateString) return t.noDeadline;
        const date = new Date(dateString);
        const today = new Date();
        const diffTime = date - today;
        const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));

        if (diffDays < 0) return t.expired;
        if (diffDays === 0) return t.closingToday;
        if (diffDays === 1) return t.closesTomorrow;
        if (diffDays <= 7) return t.closesInDays(diffDays);
        return t.closesOn(date.toLocaleDateString(isHindi ? 'hi-IN' : 'en-IN'));
    };

    const cardBg = isDark ? 'bg-[#0A1F17] border-emerald-500/20' : 'bg-white border-emerald-100';
    const hoverBorder = isDark ? 'hover:border-emerald-400/45' : 'hover:border-[#50B000]/45';
    const footerBg = isDark ? 'bg-[#05150F] border-emerald-500/15' : 'bg-[#F8FAF9] border-emerald-100';
    const textPrimary = isDark ? 'text-white' : 'text-[#06281E]';
    const textSecondary = isDark ? 'text-slate-300' : 'text-[#4B6358]';
    const textMuted = isDark ? 'text-slate-400' : 'text-slate-500';

    const isSaved = savedJobs?.includes(job.id);
    const handleSaveJob = () => {
        if (!isAuthenticated) {
            window.location.href = route('login');
            return;
        }
        onSaveJob(job.id);
    };

    return (
        <Tilt3DCard
            maxTilt={4}
            scaleOnHover={1.012}
            className={`${cardBg} group rounded-2xl shadow-sm border ${hoverBorder} transition-colors duration-300 overflow-hidden flex flex-col h-full`}
        >
            {/* Header with Company Logo */}
            <div className="p-5 flex-grow">
                <div className="flex items-start gap-4">
                    <div className="w-14 h-14 rounded-xl bg-gradient-to-br from-[#50B000] to-emerald-600 flex items-center justify-center text-white text-xl font-bold flex-shrink-0 overflow-hidden shadow-md shadow-emerald-600/20">
                        {job.company_image && !imageBroken ? (
                            <img
                                src={job.company_image}
                                alt={`${job.company} logo`}
                                width={56}
                                height={56}
                                loading="lazy"
                                decoding="async"
                                className="w-full h-full object-cover"
                                onError={() => setImageBroken(true)}
                            />
                        ) : (
                            job.company?.charAt(0)?.toUpperCase() || 'J'
                        )}
                    </div>
                    <div className="flex-1 min-w-0">
                        <h3 className={`text-lg font-bold ${textPrimary} line-clamp-1 mb-1`}>
                            {job.title}
                        </h3>
                        <p className={`${textSecondary} text-sm font-medium`}>{job.company}</p>
                    </div>

                    {/* Save/Bookmark Button - Top Right */}
                    <motion.button
                        whileTap={{ scale: 0.84 }}
                        onClick={handleSaveJob}
                        className={`p-2 rounded-lg transition-all duration-300 flex-shrink-0 ${isSaved
                            ? 'bg-emerald-100 text-emerald-700 border border-emerald-200 hover:bg-emerald-200 dark:bg-emerald-500/20 dark:text-emerald-300 dark:border-emerald-500/40'
                            : isDark
                                ? 'bg-[#061711] text-slate-300 border border-emerald-500/20 hover:bg-emerald-500/15 hover:text-white'
                                : 'bg-white text-slate-600 border border-emerald-200 hover:bg-emerald-50 hover:text-[#3A8400]'
                            }`}
                        title={isSaved ? t.removeSavedJob : isAuthenticated ? t.saveJob : t.signInToSave}
                    >
                        {isSaved ? <BookmarkCheck className="w-4 h-4" /> : <Bookmark className="w-4 h-4" />}
                    </motion.button>
                </div>

                {/* Job Meta */}
                <div className="mt-4 flex flex-wrap gap-2">
                    <span className={`px-3 py-1 rounded-full text-xs font-semibold ${getJobTypeBadge(job.job_type)}`}>
                        {job.job_type?.replace('-', ' ')?.toUpperCase()}
                    </span>
                    <span className={`px-3 py-1 rounded-full text-xs font-medium ${isDark ? 'bg-emerald-500/10 text-emerald-200' : 'bg-emerald-50 text-[#3A8400]'}`}>
                        {job.experience}
                    </span>
                </div>

                {/* Details */}
                <div className="mt-4 space-y-2">
                    <div className={`flex items-center gap-2 ${textSecondary} text-sm`}>
                        <MapPin className="w-4 h-4 text-[#50B000] dark:text-emerald-400" />
                        <span>{job.location}</span>
                    </div>
                    <div className={`flex items-center gap-2 ${textSecondary} text-sm`}>
                        <DollarSign className="w-4 h-4 text-[#50B000] dark:text-emerald-400" />
                        <span className="font-semibold text-[#3A8400] dark:text-emerald-300">{job.salary}</span>
                    </div>
                </div>

                {/* Skills Preview */}
                {job.skills && job.skills.length > 0 && (
                    <div className="mt-4">
                        <div className="flex flex-wrap gap-1.5">
                            {job.skills.slice(0, 3).map((skill, idx) => (
                                <span key={idx} className={`px-2 py-0.5 text-xs rounded-md border ${isDark ? 'bg-[#061711] text-slate-300 border-emerald-500/20' : 'bg-[#F8FAF9] text-[#4B6358] border-emerald-100'}`}>
                                    {skill}
                                </span>
                            ))}
                            {job.skills.length > 3 && (
                                <span className={`px-2 py-0.5 text-xs rounded-md ${isDark ? 'bg-[#061711] text-slate-400' : 'bg-[#F8FAF9] text-slate-500'}`}>
                                    +{job.skills.length - 3} more
                                </span>
                            )}
                        </div>
                    </div>
                )}
            </div>

            {/* Footer with Actions - Always at Bottom */}
            <div className={`px-5 py-4 ${footerBg} border-t mt-auto`}>
                <div className="flex items-center justify-between gap-2">
                    <div className={`text-xs ${textMuted}`}>
                        <div className="flex items-center gap-1">
                            <Clock className="w-3.5 h-3.5" />
                            {formatDate(job.last_date)}
                        </div>
                        <div className="mt-1">
                            {job.applicants || 0} {t.applicants}
                        </div>
                    </div>

                    <div className="flex gap-2">
                        <button
                            onClick={() => onViewDetails(job)}
                            className={`px-3.5 py-2 text-xs font-semibold rounded-xl border transition-colors ${isDark ? 'text-slate-200 bg-[#0A1F17] border-emerald-500/25 hover:bg-emerald-500/15' : 'text-[#06281E] bg-white border-emerald-200 hover:bg-emerald-50'}`}
                        >
                            {t.viewDetails}
                        </button>
                        <button
                            onClick={() => onApply(job)}
                            className="px-4 py-2 text-xs font-bold text-white bg-gradient-to-r from-[#50B000] to-emerald-600 rounded-xl hover:from-[#439600] hover:to-emerald-500 shadow-sm transition-all"
                        >
                            {t.applyNow}
                        </button>
                    </div>
                </div>
            </div>
        </Tilt3DCard>
    );
};

// Job Details Modal
const JobDetailsModal = ({ job, isOpen, onClose, hasApplied, onApply }) => {
    const [activeTab, setActiveTab] = useState('overview');
    const { copy, isHindi } = useLanguage();
    const t = copy.jobs;
    const tabLabels = {
        overview: t.tabOverview,
        requirements: t.tabRequirements,
        company: t.tabCompany,
    };

    return (
        <AnimatePresence>
            {isOpen && job && (
                <div className="fixed inset-0 z-50 overflow-y-auto">
                    <div className="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
                        {/* Backdrop */}
                        <motion.div
                            initial={{ opacity: 0 }}
                            animate={{ opacity: 1 }}
                            exit={{ opacity: 0 }}
                            transition={{ duration: 0.22 }}
                            className="fixed inset-0 bg-[#04120D]/75 backdrop-blur-sm"
                            onClick={onClose}
                        />

                        {/* Modal Panel */}
                        <motion.div
                            initial={{ opacity: 0, scale: 0.94, y: 18 }}
                            animate={{ opacity: 1, scale: 1, y: 0 }}
                            exit={{ opacity: 0, scale: 0.96, y: 12 }}
                            transition={{ duration: 0.28, ease: [0.22, 1, 0.36, 1] }}
                            className="relative inline-block w-full max-w-4xl my-8 text-left align-middle bg-white dark:bg-[#0A1F17] border border-emerald-500/20 shadow-2xl rounded-3xl overflow-hidden sm:align-middle"
                        >
                            {/* Header */}
                            <div className="relative bg-gradient-to-r from-[#04120D] via-[#08241C] to-emerald-800 px-8 py-6">
                                <button
                                    onClick={onClose}
                                    className="absolute top-4 right-4 text-white/80 hover:text-white transition-colors"
                                >
                                    <svg className="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>

                                <div className="flex items-start gap-4">
                                    <div className="w-16 h-16 rounded-xl bg-white/15 backdrop-blur flex items-center justify-center text-white text-2xl font-bold overflow-hidden border border-white/15">
                                        {job.company_image ? (
                                            <img
                                                src={job.company_image}
                                                alt={job.company}
                                                className="w-full h-full object-cover"
                                                onError={(e) => {
                                                    e.target.style.display = 'none';
                                                    e.target.parentElement.innerHTML = job.company?.charAt(0)?.toUpperCase() || 'J';
                                                }}
                                            />
                                        ) : (
                                            job.company?.charAt(0)?.toUpperCase() || 'J'
                                        )}
                                    </div>
                                    <div className="flex-1">
                                        <h2 className="text-2xl font-bold text-white mb-1">{job.title}</h2>
                                        <p className="text-emerald-200 text-lg">{job.company}</p>
                                        <div className="flex flex-wrap gap-2 mt-3">
                                            <span className="px-3 py-1 bg-white/15 backdrop-blur rounded-full text-white text-xs font-semibold">
                                                {job.job_type?.replace('-', ' ')?.toUpperCase()}
                                            </span>
                                            <span className="px-3 py-1 bg-white/15 backdrop-blur rounded-full text-white text-xs font-semibold">
                                                {job.location}
                                            </span>
                                            <span className="px-3 py-1 bg-white/15 backdrop-blur rounded-full text-white text-xs font-semibold">
                                                {job.experience}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {/* Tabs with Framer Motion shared underline */}
                            <div className="border-b border-emerald-100 dark:border-emerald-500/20 px-8">
                                <div className="flex gap-6">
                                    {['overview', 'requirements', 'company'].map((tab) => {
                                        const isTabActive = activeTab === tab;
                                        return (
                                            <button
                                                key={tab}
                                                onClick={() => setActiveTab(tab)}
                                                className={`relative py-4 text-sm font-semibold transition-colors capitalize ${isTabActive
                                                    ? 'text-[#3A8400] dark:text-[#80D000]'
                                                    : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'
                                                    }`}
                                            >
                                                {tabLabels[tab] || tab}
                                                {isTabActive && (
                                                    <motion.span
                                                        layoutId="jobModalActiveTab"
                                                        transition={{ type: 'spring', stiffness: 380, damping: 30 }}
                                                        className="absolute bottom-0 left-0 right-0 h-0.5 rounded-full bg-gradient-to-r from-[#50B000] to-emerald-500"
                                                    />
                                                )}
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>

                            {/* Content */}
                            <div className="p-8 max-h-[60vh] overflow-y-auto">
                                <AnimatePresence mode="wait">
                                    {activeTab === 'overview' && (
                                        <motion.div
                                            key="overview"
                                            initial={{ opacity: 0, y: 8 }}
                                            animate={{ opacity: 1, y: 0 }}
                                            exit={{ opacity: 0, y: -6 }}
                                            transition={{ duration: 0.18 }}
                                            className="space-y-6"
                                        >
                                            <div className="grid grid-cols-3 gap-4">
                                                <div className="p-4 bg-[#F8FAF9] dark:bg-[#05150F] border border-emerald-100 dark:border-emerald-500/15 rounded-xl">
                                                    <p className="text-slate-500 dark:text-slate-400 text-sm mb-1">Salary</p>
                                                    <p className="text-lg font-semibold text-[#3A8400] dark:text-emerald-300">{job.salary}</p>
                                                </div>
                                                <div className="p-4 bg-[#F8FAF9] dark:bg-[#05150F] border border-emerald-100 dark:border-emerald-500/15 rounded-xl">
                                                    <p className="text-slate-500 dark:text-slate-400 text-sm mb-1">{t.experience}</p>
                                                    <p className="text-lg font-semibold text-slate-900 dark:text-white">{job.experience}</p>
                                                </div>
                                                <div className="p-4 bg-[#F8FAF9] dark:bg-[#05150F] border border-emerald-100 dark:border-emerald-500/15 rounded-xl">
                                                    <p className="text-slate-500 dark:text-slate-400 text-sm mb-1">{t.applicants}</p>
                                                    <p className="text-lg font-semibold text-slate-900 dark:text-white">{job.applicants || 0}</p>
                                                </div>
                                            </div>

                                            <div>
                                                <h3 className="text-lg font-semibold text-slate-900 dark:text-white mb-3">{t.aboutRole}</h3>
                                                <p className="text-slate-600 dark:text-slate-300 leading-relaxed whitespace-pre-line">{job.description}</p>
                                            </div>

                                            {job.skills && job.skills.length > 0 && (
                                                <div>
                                                    <h3 className="text-lg font-semibold text-slate-900 dark:text-white mb-3">{t.requiredSkills}</h3>
                                                    <div className="flex flex-wrap gap-2">
                                                        {job.skills.map((skill, idx) => (
                                                            <span key={idx} className="px-3 py-1.5 bg-emerald-50 dark:bg-emerald-500/15 text-[#3A8400] dark:text-emerald-300 text-sm rounded-lg border border-emerald-100 dark:border-emerald-500/25">
                                                                {skill}
                                                            </span>
                                                        ))}
                                                    </div>
                                                </div>
                                            )}

                                            {job.perks && job.perks.length > 0 && (
                                                <div>
                                                    <h3 className="text-lg font-semibold text-slate-900 dark:text-white mb-3">{t.perks}</h3>
                                                    <div className="flex flex-wrap gap-2">
                                                        {job.perks.map((perk, idx) => (
                                                            <span
                                                                key={idx}
                                                                className="px-3 py-2 bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 rounded-lg text-sm font-medium border border-emerald-100 dark:border-emerald-500/25 flex items-center gap-1.5"
                                                            >
                                                                <svg className="w-4 h-4 text-emerald-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" />
                                                                </svg>
                                                                {perk}
                                                            </span>
                                                        ))}
                                                    </div>
                                                </div>
                                            )}
                                        </motion.div>
                                    )}

                                    {activeTab === 'requirements' && (
                                        <motion.div
                                            key="requirements"
                                            initial={{ opacity: 0, y: 8 }}
                                            animate={{ opacity: 1, y: 0 }}
                                            exit={{ opacity: 0, y: -6 }}
                                            transition={{ duration: 0.18 }}
                                            className="space-y-6"
                                        >
                                            {(job.qualifications) && (
                                                <div>
                                                    <h3 className="text-lg font-semibold text-slate-900 dark:text-white mb-3">{t.requirements}</h3>
                                                    <div className="p-4 bg-[#F8FAF9] dark:bg-[#05150F] rounded-xl border border-emerald-100 dark:border-emerald-500/20">
                                                        <p className="text-slate-700 dark:text-slate-300 leading-relaxed whitespace-pre-line">
                                                            {job.qualifications || t.noQualifications}
                                                        </p>
                                                    </div>
                                                </div>
                                            )}

                                            <div>
                                                <h3 className="text-lg font-semibold text-slate-900 dark:text-white mb-3">{t.responsibilities}</h3>
                                                <div className="p-4 bg-[#F8FAF9] dark:bg-[#05150F] rounded-xl border border-emerald-100 dark:border-emerald-500/20">
                                                    <p className="text-slate-700 dark:text-slate-300 leading-relaxed whitespace-pre-line">
                                                        {job.key_responsibilities || job.keyResponsibilities || t.noResponsibilities}
                                                    </p>
                                                </div>
                                            </div>
                                        </motion.div>
                                    )}

                                    {activeTab === 'company' && (
                                        <motion.div
                                            key="company"
                                            initial={{ opacity: 0, y: 8 }}
                                            animate={{ opacity: 1, y: 0 }}
                                            exit={{ opacity: 0, y: -6 }}
                                            transition={{ duration: 0.18 }}
                                            className="space-y-6"
                                        >
                                            <div className="p-4 bg-[#F8FAF9] dark:bg-[#05150F] rounded-xl border border-emerald-100 dark:border-emerald-500/15">
                                                <p className="text-slate-500 dark:text-slate-400 text-sm mb-1">Posted by</p>
                                                <p className="text-lg font-semibold text-slate-900 dark:text-white">{job.creator?.name || 'Admin'}</p>
                                            </div>
                                            <div className="p-4 bg-[#F8FAF9] dark:bg-[#05150F] rounded-xl border border-emerald-100 dark:border-emerald-500/15">
                                                <p className="text-slate-500 dark:text-slate-400 text-sm mb-1">Posted on</p>
                                                <p className="text-lg font-semibold text-slate-900 dark:text-white">
                                                    {new Date(job.created_at).toLocaleDateString(isHindi ? 'hi-IN' : 'en-IN', {
                                                        year: 'numeric',
                                                        month: 'long',
                                                        day: 'numeric'
                                                    })}
                                                </p>
                                            </div>
                                            {job.last_date && (
                                                <div className="p-4 bg-[#F8FAF9] dark:bg-[#05150F] rounded-xl border border-emerald-100 dark:border-emerald-500/15">
                                                    <p className="text-slate-500 dark:text-slate-400 text-sm mb-1">Application Deadline</p>
                                                    <p className="text-lg font-semibold text-slate-900 dark:text-white">
                                                        {new Date(job.last_date).toLocaleDateString(isHindi ? 'hi-IN' : 'en-IN', {
                                                            year: 'numeric',
                                                            month: 'long',
                                                            day: 'numeric'
                                                        })}
                                                    </p>
                                                </div>
                                            )}
                                        </motion.div>
                                    )}
                                </AnimatePresence>
                            </div>

                            {/* Footer */}
                            <div className="px-8 py-5 bg-[#F8FAF9] dark:bg-[#05150F] border-t border-emerald-100 dark:border-emerald-500/20 flex justify-end gap-3">
                                <button
                                    onClick={onClose}
                                    className="px-6 py-2.5 text-sm font-medium text-slate-700 dark:text-slate-200 bg-white dark:bg-[#0A1F17] border border-slate-300 dark:border-emerald-500/25 rounded-xl hover:bg-slate-50 dark:hover:bg-emerald-500/15 transition-colors"
                                >
                                    Close
                                </button>
                                {hasApplied ? (
                                    <button
                                        disabled
                                        className="px-6 py-2.5 text-sm font-medium text-green-700 bg-green-50 border border-green-200 rounded-xl cursor-not-allowed flex items-center gap-1"
                                    >
                                        <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" />
                                        </svg>
                                        Applied
                                    </button>
                                ) : (
                                    <button
                                        onClick={() => onApply(job)}
                                        className="px-6 py-2.5 text-sm font-bold text-white bg-gradient-to-r from-[#50B000] to-emerald-600 rounded-xl hover:from-[#439600] hover:to-emerald-500 transition-colors"
                                    >
                                        {t.applyNow}
                                    </button>
                                )}
                            </div>
                        </motion.div>
                    </div>
                </div>
            )}
        </AnimatePresence>
    );
};

function PublicJobListingsContent({ auth, jobs, jobsPagination = null, filters = {} }) {
    const [selectedJob, setSelectedJob] = useState(null);
    const [showDetailsModal, setShowDetailsModal] = useState(false);
    const { isDark } = useTheme();
    const { locale, isHindi, copy, localizedPath } = useLanguage();
    const t = copy.jobs;
    const jobsPath = localizedPath('/jobs');
    const [searchQuery, setSearchQuery] = useState(filters.search ?? '');
    const [selectedType, setSelectedType] = useState(filters.job_type ?? '');
    const [selectedLocation, setSelectedLocation] = useState(filters.location ?? '');
    const [filteredJobs, setFilteredJobs] = useState(jobs || []);
    const isAuthenticated = !!auth?.user;
    const [savedJobs, setSavedJobs] = useState([]);

    const lastServerFilterRef = useRef(JSON.stringify({
        search: (filters.search ?? '').trim(),
        job_type: filters.job_type ?? '',
        location: (filters.location ?? '').trim(),
    }));

    useEffect(() => {
        setSearchQuery(filters.search ?? '');
        setSelectedType(filters.job_type ?? '');
        setSelectedLocation(filters.location ?? '');
    }, [filters.job_type, filters.location, filters.search]);

    useEffect(() => {
        const nextFilters = {
            search: searchQuery.trim(),
            job_type: selectedType,
            location: selectedLocation.trim(),
        };
        const serialized = JSON.stringify(nextFilters);
        if (serialized === lastServerFilterRef.current) {
            return;
        }

        const timer = setTimeout(() => {
            lastServerFilterRef.current = serialized;
            const query = {};
            if (nextFilters.search) query.search = nextFilters.search;
            if (nextFilters.job_type) query.job_type = nextFilters.job_type;
            if (nextFilters.location) query.location = nextFilters.location;
            router.get(jobsPath, query, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        }, 300);

        return () => clearTimeout(timer);
    }, [searchQuery, selectedType, selectedLocation, jobsPath]);

    // Filter jobs based on search and filters
    useEffect(() => {
        let filtered = jobs || [];

        // Search filter
        if (searchQuery) {
            filtered = filtered.filter(job =>
                job.title?.toLowerCase().includes(searchQuery.toLowerCase()) ||
                job.company?.toLowerCase().includes(searchQuery.toLowerCase()) ||
                job.location?.toLowerCase().includes(searchQuery.toLowerCase())
            );
        }

        // Job type filter
        if (selectedType) {
            filtered = filtered.filter(job =>
                job.job_type?.toLowerCase() === selectedType.toLowerCase()
            );
        }

        // Location filter
        if (selectedLocation) {
            filtered = filtered.filter(job =>
                job.location?.toLowerCase().includes(selectedLocation.toLowerCase())
            );
        }

        setFilteredJobs(filtered);
    }, [jobs, searchQuery, selectedType, selectedLocation]);

    // Get unique locations from jobs
    const jobTypes = ['Full Time', 'Part Time', 'Contract', 'Internship', 'Freelance', 'Remote'];

    const handlePageChange = (page) => {
        if (!jobsPagination || page < 1 || page > jobsPagination.last_page || page === jobsPagination.current_page) {
            return;
        }

        const query = { page };
        if (searchQuery) query.search = searchQuery;
        if (selectedType) query.job_type = selectedType;
        if (selectedLocation) query.location = selectedLocation;

        router.get(jobsPath, query, {
            preserveState: true,
            preserveScroll: false,
        });
    };

    const handleViewDetails = (job) => {
        setSelectedJob(job);
        setShowDetailsModal(true);
    };

    const handleApply = () => {
        if (auth?.guard === 'member') {
            window.location.href = route('member.jobs.index');
            return;
        }

        if (!auth?.user) {
            window.location.href = route('login');
            return;
        }

        window.location.href = route('login');
    };

    const handleCloseModal = () => {
        setShowDetailsModal(false);
        setSelectedJob(null);
    };

    const handleSaveJob = (jobId) => {
        if (savedJobs.includes(jobId)) {
            setSavedJobs(savedJobs.filter(id => id !== jobId));
        } else {
            setSavedJobs([...savedJobs, jobId]);
        }
    };

    const jobsRootRef = useRef(null);
    const bgColor = isDark ? 'bg-[#04120D]' : 'bg-[#F8FAF9]';
    const textColor = isDark ? 'text-white' : 'text-[#06281E]';
    const subTextColor = isDark ? 'text-slate-300' : 'text-[#4B6358]';

    useEffect(() => {
        if (!jobsRootRef.current || prefersReducedMotion()) return undefined;
        registerPublicGsapPlugins();

        const ctx = gsap.context(() => {
            gsap.from('.job-card-anim', {
                y: 22,
                scale: 0.97,
                opacity: 0,
                duration: 0.55,
                stagger: 0.05,
                ease: 'power3.out',
                clearProps: 'transform,opacity',
                scrollTrigger: {
                    trigger: '#jobs-grid-container',
                    start: 'top 88%',
                    once: true,
                },
            });
        }, jobsRootRef);

        return () => ctx.revert();
    }, [filteredJobs]);

    const { seo } = usePage().props;
    const origin = resolveSeoOrigin(seo);
    const pageTitle = t.seo.title;
    const pageDescription = t.seo.description;
    const canonical = `${origin}${jobsPath}`;
    const ogImage = `${origin}/images/Logo_1.jpeg`;
    const hasFiltersOrPagination =
        Boolean(filters?.search || filters?.job_type || filters?.location) ||
        Number(jobsPagination?.current_page || 1) > 1;
    const robotsDirective = hasFiltersOrPagination ? 'noindex, follow' : 'index, follow';
    const alternates = hasFiltersOrPagination ? {} : (seo?.alternates || {});
    const ogLocale = seo?.og_locale || (locale === 'hi' ? 'hi_IN' : 'en_US');
    const ogLocaleAlt = seo?.og_locale_alternate || (locale === 'hi' ? 'en_US' : 'hi_IN');

    return (
        <>
            <Head title={pageTitle}>
                <meta head-key="description" name="description" content={pageDescription} />
                <meta head-key="robots" name="robots" content={robotsDirective} />
                <link head-key="canonical" rel="canonical" href={canonical} />
                {alternates.en && <link head-key="hreflang-en" rel="alternate" hrefLang="en" href={alternates.en} />}
                {alternates.hi && <link head-key="hreflang-hi" rel="alternate" hrefLang="hi" href={alternates.hi} />}
                {alternates['x-default'] && <link head-key="hreflang-x-default" rel="alternate" hrefLang="x-default" href={alternates['x-default']} />}
                <meta head-key="og:type" property="og:type" content="website" />
                <meta head-key="og:locale" property="og:locale" content={ogLocale} />
                <meta head-key="og:locale:alternate" property="og:locale:alternate" content={ogLocaleAlt} />
                <meta head-key="og:title" property="og:title" content={pageTitle} />
                <meta head-key="og:description" property="og:description" content={pageDescription} />
                <meta head-key="og:url" property="og:url" content={canonical} />
                <meta head-key="og:image" property="og:image" content={ogImage} />
                <meta head-key="twitter:card" name="twitter:card" content="summary_large_image" />
                <meta head-key="twitter:title" name="twitter:title" content={pageTitle} />
                <meta head-key="twitter:description" name="twitter:description" content={pageDescription} />
                <meta head-key="twitter:image" name="twitter:image" content={ogImage} />
                <script type="application/ld+json" head-key="jsonld-0">
                    {serializeJsonLd(buildJobsSchema(origin, pageTitle, pageDescription, initialJobs, jobsPagination, locale))}
                </script>
            </Head>
            <HomepageLayout>
                <div ref={jobsRootRef} className={`min-h-screen pt-24 pb-16 transition-colors duration-300 ${bgColor}`}>
                    {/* Phase 5A: Low-Key Field Expedition Living Photo Header */}
                    <section id="jobs-hero" className="mx-auto max-w-[1400px] px-4 pt-4 sm:px-6 lg:px-8">
                        <OpticalDepthFrame
                            tone="lowkey"
                            badge={
                                isHindi
                                    ? 'सर्वेक्षण करियर रडार · लिविंग फोटो'
                                    : 'SURVEY CAREER RADAR · LIVING PHOTO'
                            }
                            coordinates={`${jobsPagination?.total ?? filteredJobs?.length ?? 0} OPEN POSITIONS`}
                            caption={
                                isHindi
                                    ? 'भूमि सर्वेक्षक, टोटल स्टेशन ऑपरेटर, CAD ड्राफ्ट्समैन और ड्राइवर भूमिकाएं'
                                    : 'Field Surveyors, Total Station Operators, CAD Draftsmen & Fleet Roles'
                            }
                            scaleLabel="EXPEDITION OPTICS"
                        >
                            <div className="grid items-stretch lg:grid-cols-12">
                                <div className="flex flex-col justify-between p-6 sm:p-9 lg:col-span-6">
                                    <div>
                                        <span className="inline-flex items-center gap-2 rounded-full border border-emerald-400/35 bg-emerald-500/15 px-3.5 py-1 text-xs font-bold uppercase tracking-wider text-emerald-300">
                                            <Briefcase size={14} />
                                            <span className="tabular-nums">
                                                {jobsPagination?.total ?? filteredJobs?.length ?? 0}
                                            </span>
                                            <span>{t.jobsWord || 'Jobs'}</span>
                                        </span>
                                        <SplitHeading
                                            as="h1"
                                            variant="lines"
                                            immediate
                                            className="mt-4 text-3xl font-extrabold tracking-tight text-white sm:text-4xl lg:text-5xl lg:leading-[1.08]"
                                        >
                                            {t.h1}
                                        </SplitHeading>
                                        <PixelBarPrimitive align="left" className="mt-4" widthClass="w-24" />
                                        <p className="mt-4 max-w-xl text-sm leading-relaxed text-slate-300 sm:text-base">
                                            {t.intro}
                                        </p>
                                    </div>

                                    <div className="mt-7 flex flex-wrap items-center gap-3">
                                        <Link
                                            href={localizedPath('/companies')}
                                            className="rounded-xl border border-emerald-400/35 bg-white/5 px-4 py-2.5 text-sm font-semibold text-emerald-200 transition-colors hover:bg-emerald-500/20 hover:text-white"
                                        >
                                            {t.hiringCompanies}
                                        </Link>
                                        {auth?.user ? (
                                            <Link
                                                href={route('member.dashboard')}
                                                className="group sr-cta-sheen rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-5 py-2.5 text-sm font-bold text-white shadow-lg shadow-emerald-600/25 transition-all hover:from-[#439600] hover:to-emerald-500"
                                            >
                                                <RollButtonContent>
                                                    <span>{t.dashboard}</span>
                                                </RollButtonContent>
                                            </Link>
                                        ) : (
                                            <Link
                                                href={route('login')}
                                                className="group sr-cta-sheen rounded-xl bg-gradient-to-r from-[#50B000] to-emerald-600 px-5 py-2.5 text-sm font-bold text-white shadow-lg shadow-emerald-600/25 transition-all hover:from-[#439600] hover:to-emerald-500"
                                            >
                                                <RollButtonContent>
                                                    <span>{t.signIn}</span>
                                                </RollButtonContent>
                                            </Link>
                                        )}
                                    </div>
                                </div>

                                {/* Right: Bespoke Low-Key Bridge Ridge Survey Expedition Living Photo */}
                                <div className="relative min-h-[250px] border-t border-emerald-500/15 lg:col-span-6 lg:min-h-[340px] lg:border-l lg:border-t-0">
                                    <LivingPhotoStage
                                        src="/images/cinematic/jobs-field-expedition.jpg"
                                        depthSrc="/images/cinematic/jobs-field-expedition-depth.jpg"
                                        alt="Low-key blue-hour field survey prism and carbon tripod glowing with an emerald EDM pulse along a highway bridge construction ridge"
                                        preset="expedition"
                                        intensity={0.78}
                                        priority
                                        className="h-full w-full"
                                    >
                                        <div className="flex h-full flex-col justify-between bg-gradient-to-t from-[#030B08]/80 via-transparent to-[#030B08]/25 p-5">
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="inline-flex items-center gap-1.5 rounded-full border border-emerald-400/35 bg-[#04120D]/80 px-3 py-1 font-mono text-[10px] font-bold uppercase tracking-[0.14em] text-emerald-300 backdrop-blur-md">
                                                    <span className="h-1.5 w-1.5 rounded-full bg-[#80D000] animate-pulse" />
                                                    LIVE FIELD ROLES
                                                </span>
                                                <span className="rounded-full border border-white/15 bg-[#04120D]/75 px-2.5 py-1 font-mono text-[10px] text-slate-200 backdrop-blur-md">
                                                    EDM PRISM · LOCK
                                                </span>
                                            </div>
                                            <p className="max-w-sm text-xs font-medium text-emerald-100/90">
                                                {isHindi
                                                    ? 'सक्रिय सर्वेक्षण और इंफ्रास्ट्रक्चर प्रोजेक्ट्स में सीधे आवेदन करें'
                                                    : 'Apply directly to active surveying and civil infrastructure teams'}
                                            </p>
                                        </div>
                                    </LivingPhotoStage>
                                </div>
                            </div>
                        </OpticalDepthFrame>
                    </section>

                    {/* Phase 5B: Filters Section */}
                    <div id="jobs-filters" className="mx-auto max-w-[1400px] px-4 py-6 sm:px-6 lg:px-8">
                        <div className={`${isDark ? 'bg-[#0A1F17] border-emerald-500/20' : 'bg-white border-emerald-100 shadow-sm'} rounded-2xl border p-6`}>
                            <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
                                {/* Search Input */}
                                <div className="relative">
                                    <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                        <svg className="h-5 w-5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                        </svg>
                                    </div>

                                    {/* Job Type Filter */}
                                    <select
                                        aria-label={t.typeLabel}
                                        value={selectedType}
                                        onChange={(e) => setSelectedType(e.target.value)}
                                        className={`w-full px-4 py-3 border rounded-xl focus:ring-2 focus:ring-[#50B000]/25 focus:border-[#50B000] focus:outline-none ${isDark ? 'bg-[#04120D] border-emerald-500/25 text-white' : 'bg-[#F8FAF9] border-emerald-200 text-[#06281E]'
                                            }`}
                                    >
                                        <option value="">{t.allTypes}</option>
                                        {jobTypes.map((type) => (
                                            <option key={type} value={type}>
                                                {type.replace('-', ' ').replace(/\b\w/g, l => l.toUpperCase())}
                                            </option>
                                        ))}
                                    </select>

                                    {/* Main Content */}
                                    <div id="jobs-grid-container" className="mx-auto max-w-[1400px] px-4 py-8 sm:px-6 lg:px-8">
                                        <h2 className={`text-xl font-bold mb-6 ${textColor}`}>
                                            {t.sectionHeading}
                                        </h2>
                                        {!filteredJobs || filteredJobs.length === 0 ? (
                                            <div className={`text-center py-16 rounded-2xl border animate-fadeUp ${isDark ? 'bg-[#0A1F17] border-emerald-500/20' : 'bg-white border-emerald-100'}`}>
                                                <Briefcase className={`w-16 h-16 mx-auto mb-4 ${subTextColor}`} />
                                                <h3 className={`text-xl font-semibold mb-2 ${textColor}`}>{t.noJobsTitle}</h3>
                                                <p className={`${subTextColor} mb-6`}>{t.noJobsBody}</p>
                                                <Link
                                                    href={localizedPath('/homepage')}
                                                    className="inline-flex items-center gap-2 px-6 py-3 bg-gradient-to-r from-[#50B000] to-emerald-600 text-white font-semibold rounded-xl hover:from-[#439600] hover:to-emerald-500 transition-colors"
                                                >
                                                    {t.backHome}
                                                    <ArrowRight className="w-4 h-4" />
                                                </Link>
                                            </div>
                                        ) : (
                                            <div className="grid md:grid-cols-2 lg:grid-cols-3 gap-6">
                                                {filteredJobs.map((job) => (
                                                    <div key={job.id} className="job-card-anim h-full">
                                                        <CandidateJobCard
                                                            job={job}
                                                            onViewDetails={handleViewDetails}
                                                            onApply={handleApply}
                                                            isDark={isDark}
                                                            isAuthenticated={isAuthenticated}
                                                            onSaveJob={handleSaveJob}
                                                            savedJobs={savedJobs}
                                                        />
                                                    </div>

                                {/* Clear Filters Button */ }
                                                    < button
                                    onClick = {() => {
                                                    setSearchQuery('');
                                                setSelectedType('');
                                                setSelectedLocation('');
                                    }}
                                                className="px-6 py-3 bg-gradient-to-r from-[#50B000] to-emerald-600 text-white rounded-xl hover:from-[#439600] hover:to-emerald-500 transition-colors font-semibold shadow-sm"
                                >
                                                {t.clearFilters}
                                            </button>
                            </div>

                                    {/* Active Filters Display */}
                                    <AnimatePresence>
                                        {(searchQuery || selectedType || selectedLocation) && (
                                            <motion.div
                                                initial={{ opacity: 0, y: -6 }}
                                                animate={{ opacity: 1, y: 0 }}
                                                exit={{ opacity: 0, y: -6 }}
                                                className="mt-4 flex flex-wrap gap-2"
                                            >
                                                {searchQuery && (
                                                    <motion.span
                                                        layout
                                                        initial={{ scale: 0.9, opacity: 0 }}
                                                        animate={{ scale: 1, opacity: 1 }}
                                                        exit={{ scale: 0.9, opacity: 0 }}
                                                        className="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-[#2E6B00] dark:bg-emerald-500/20 dark:text-emerald-300"
                                                    >
                                                        Search: {searchQuery}
                                                        <button onClick={() => setSearchQuery('')} className="ml-2 hover:opacity-75">×</button>
                                                    </motion.span>
                                                )}
                                                {selectedType && (
                                                    <motion.span
                                                        layout
                                                        initial={{ scale: 0.9, opacity: 0 }}
                                                        animate={{ scale: 1, opacity: 1 }}
                                                        exit={{ scale: 0.9, opacity: 0 }}
                                                        className="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-lime-100 text-lime-800 dark:bg-lime-500/20 dark:text-lime-300"
                                                    >
                                                        Type: {selectedType}
                                                        <button onClick={() => setSelectedType('')} className="ml-2 hover:opacity-75">×</button>
                                                    </motion.span>
                                                )}
                                                {selectedLocation && (
                                                    <motion.span
                                                        layout
                                                        initial={{ scale: 0.9, opacity: 0 }}
                                                        animate={{ scale: 1, opacity: 1 }}
                                                        exit={{ scale: 0.9, opacity: 0 }}
                                                        className="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-teal-100 text-teal-800 dark:bg-teal-500/20 dark:text-teal-300"
                                                    >
                                                        Location: {selectedLocation}
                                                        <button onClick={() => setSelectedLocation('')} className="ml-2 hover:opacity-75">×</button>
                                                    </motion.span>
                                                )}
                                            </motion.div>
                                        )}
                                    </AnimatePresence>
                                </div>
                            </div>

                            {/* Main Content */}
                            <div id="jobs-grid-container" className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
                                <h2 className={`text-xl font-bold mb-6 ${textColor}`}>
                                    {t.sectionHeading}
                                </h2>
                                {!filteredJobs || filteredJobs.length === 0 ? (
                                    <div className={`text-center py-16 rounded-2xl border animate-fadeUp ${isDark ? 'bg-[#0A1F17] border-emerald-500/20' : 'bg-white border-emerald-100'}`}>
                                        <Briefcase className={`w-16 h-16 mx-auto mb-4 ${subTextColor}`} />
                                        <h3 className={`text-xl font-semibold mb-2 ${textColor}`}>{t.noJobsTitle}</h3>
                                        <p className={`${subTextColor} mb-6`}>{t.noJobsBody}</p>
                                        <Link
                                            href={localizedPath('/homepage')}
                                            className="inline-flex items-center gap-2 px-6 py-3 bg-gradient-to-r from-[#50B000] to-emerald-600 text-white font-semibold rounded-xl hover:from-[#439600] hover:to-emerald-500 transition-colors"
                                        >
                                            {t.backHome}
                                            <ArrowRight className="w-4 h-4" />
                                        </Link>
                                    </div>
                                ) : (
                                    <div className="grid md:grid-cols-2 lg:grid-cols-3 gap-6">
                                        {filteredJobs.map((job) => (
                                            <div key={job.id} className="job-card-anim h-full">
                                                <CandidateJobCard
                                                    job={job}
                                                    onViewDetails={handleViewDetails}
                                                    onApply={handleApply}
                                                    isDark={isDark}
                                                    isAuthenticated={isAuthenticated}
                                                    onSaveJob={handleSaveJob}
                                                    savedJobs={savedJobs}
                                                />
                                            </div>
                                        ))}
                                    </div>
                                )}
                                {jobsPagination && jobsPagination.last_page > 1 && (
                                    <div className="mt-8 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-t border-emerald-500/15 pt-6 text-sm text-slate-600 dark:text-slate-300">
                                        <div>
                                            {t.showing}{' '}
                                            <span className="font-semibold text-[#06281E] dark:text-white">
                                                {jobsPagination.from ?? 0}
                                            </span>
                                            {' - '}
                                            <span className="font-semibold text-[#06281E] dark:text-white">
                                                {jobsPagination.to ?? 0}
                                            </span>
                                            {` ${t.of} `}
                                            <span className="font-semibold text-[#06281E] dark:text-white">
                                                {jobsPagination.total ?? 0}
                                            </span>{' '}
                                            {t.jobsWord}
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <button
                                                type="button"
                                                disabled={jobsPagination.current_page <= 1}
                                                onClick={() => handlePageChange(jobsPagination.current_page - 1)}
                                                className="px-4 py-2 rounded-xl border border-emerald-200 dark:border-emerald-500/25 bg-white dark:bg-[#0A1F17] hover:bg-emerald-50 dark:hover:bg-emerald-500/15 disabled:opacity-40 disabled:cursor-not-allowed font-medium transition"
                                            >
                                                {t.previous}
                                            </button>
                                            <span className="px-3 font-medium">
                                                {t.pageWord} {jobsPagination.current_page} {t.of} {jobsPagination.last_page}
                                            </span>
                                            <button
                                                type="button"
                                                disabled={jobsPagination.current_page >= jobsPagination.last_page}
                                                onClick={() => handlePageChange(jobsPagination.current_page + 1)}
                                                className="px-4 py-2 rounded-xl border border-emerald-200 dark:border-emerald-500/25 bg-white dark:bg-[#0A1F17] hover:bg-emerald-50 dark:hover:bg-emerald-500/15 disabled:opacity-40 disabled:cursor-not-allowed font-medium transition"
                                            >
                                                {t.next}
                                            </button>
                                        </div>
                                    </div>
                                )}
                            </div>

                            {/* Modals */}
                            <JobDetailsModal
                                job={selectedJob}
                                isOpen={showDetailsModal}
                                onClose={handleCloseModal}
                                hasApplied={false}
                                onApply={handleApply}
                            />
                        </div>
                    </HomepageLayout>
                </>
                );
}

                export default function PublicJobListings(props) {
    return (
                <ThemeProvider>
                    <LanguageProvider>
                        <PublicJobListingsContent {...props} />
                    </LanguageProvider>
                </ThemeProvider>
                );
}

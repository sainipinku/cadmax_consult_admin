import {
    INNER_PROJECT_LOGO_FALLBACK_SRC,
    INNER_PROJECT_LOGO_SRC,
} from "@/Components/ApplicationLogo";

/**
 * Shared public-site brand mark displaying Logo_1.jpeg alongside the Track My Survey name.
 */
export default function PublicBrandMark({
    isDark = false,
    subtitle = null,
    size = "md",
    hideTextOnMobile = false,
}) {
    const isSmall = size === "sm";

    return (
        <div className="flex items-center gap-3">
            <span
                className={`inline-flex shrink-0 items-center justify-center bg-white shadow-sm ${
                    isSmall
                        ? "rounded-lg px-2 py-0.5 ring-1 ring-slate-200/80 dark:ring-white/20"
                        : "rounded-xl px-2.5 py-1 ring-1 ring-slate-200/80 dark:ring-white/15"
                }`}
            >
                <img
                    src={INNER_PROJECT_LOGO_FALLBACK_SRC}
                    alt="Track My Survey Logo"
                    width={isSmall ? 120 : 140}
                    height={isSmall ? 32 : 40}
                    decoding="async"
                    fetchPriority="high"
                    className={`w-auto object-contain ${
                        isSmall ? "h-8 max-w-[120px]" : "h-10 max-w-[140px]"
                    }`}
                    onError={(e) => {
                        e.currentTarget.onerror = null;
                        e.currentTarget.src = INNER_PROJECT_LOGO_SRC;
                    }}
                />
            </span>
            <div className={`${hideTextOnMobile ? "hidden sm:block" : "block"} leading-tight`}>
                <div
                    className={`font-extrabold tracking-tight ${
                        isSmall ? "text-sm" : "text-lg"
                    } ${isDark ? "text-white" : "text-[#08241C]"}`}
                >
                    Track My Survey
                </div>
                {subtitle && (
                    <div
                        className={`${
                            isSmall
                                ? "text-[10px] tracking-[0.22em] text-slate-400"
                                : "bg-gradient-to-r from-[#50B000] to-emerald-500 bg-clip-text text-[9px] tracking-[0.22em] text-transparent dark:from-[#80D000] dark:to-emerald-400"
                        } font-bold uppercase`}
                    >
                        {subtitle}
                    </div>
                )}
            </div>
        </div>
    );
}

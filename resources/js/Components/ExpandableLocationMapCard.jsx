import { useEffect, useMemo, useRef, useState } from "react";
import { usePage } from "@inertiajs/react";
import { GoogleMap, MarkerF, useJsApiLoader } from "@react-google-maps/api";
import gsap from "gsap";
import {
    FaCheck,
    FaCompressAlt,
    FaCopy,
    FaExpandAlt,
    FaExternalLinkAlt,
    FaMapMarkerAlt,
    FaMinus,
    FaTimes,
} from "react-icons/fa";
import Modal from "@/Components/Modal";
import {
    GOOGLE_MAPS_LIBRARIES,
    GOOGLE_MAPS_LOADER_ID,
    resolveGoogleMapsApiKey,
} from "@/lib/googleMaps";
import { buildOpenStreetMapEmbedUrl, resolveGpsLocationStatus } from "@/lib/gpsStatus";

function GoogleMapLiveCanvas({ apiKey, latitude, longitude, zoom = 16, interactive = true, onAuthError }) {
    const { isLoaded, loadError } = useJsApiLoader({
        googleMapsApiKey: apiKey,
        libraries: GOOGLE_MAPS_LIBRARIES,
        id: GOOGLE_MAPS_LOADER_ID,
    });

    useEffect(() => {
        if (typeof window === "undefined") return;
        const previousHandler = window.gm_authFailure;
        window.gm_authFailure = () => {
            onAuthError?.();
            if (typeof previousHandler === "function") {
                previousHandler();
            }
        };
        return () => {
            window.gm_authFailure = previousHandler;
        };
    }, [onAuthError]);

    const center = useMemo(() => ({ lat: latitude, lng: longitude }), [latitude, longitude]);

    if (loadError) {
        return null;
    }

    if (!isLoaded) {
        return (
            <div className="flex h-full w-full items-center justify-center bg-slate-100 text-xs text-slate-500 dark:bg-slate-900 dark:text-slate-400">
                Loading live map...
            </div>
        );
    }

    return (
        <GoogleMap
            mapContainerStyle={{ width: "100%", height: "100%" }}
            center={center}
            zoom={zoom}
            options={{
                disableDefaultUI: !interactive,
                zoomControl: interactive,
                streetViewControl: false,
                mapTypeControl: interactive,
                fullscreenControl: false,
                draggable: interactive,
                scrollwheel: interactive,
            }}
        >
            <MarkerF position={center} />
        </GoogleMap>
    );
}

function MapViewportRenderer({ latitude, longitude, zoom = 16, interactive = true, title = "Location map" }) {
    const page = usePage();
    const apiKey = resolveGoogleMapsApiKey(null, page?.props);
    const [googleAuthFailed, setGoogleAuthFailed] = useState(false);

    const osmEmbedUrl = useMemo(
        () => buildOpenStreetMapEmbedUrl(latitude, longitude, zoom >= 16 ? 0.004 : 0.008),
        [latitude, longitude, zoom]
    );

    if (apiKey && !googleAuthFailed) {
        return (
            <GoogleMapLiveCanvas
                apiKey={apiKey}
                latitude={latitude}
                longitude={longitude}
                zoom={zoom}
                interactive={interactive}
                onAuthError={() => setGoogleAuthFailed(true)}
            />
        );
    }

    return (
        <iframe
            title={title}
            src={osmEmbedUrl}
            loading="lazy"
            className={`h-full w-full border-0 ${interactive ? "" : "pointer-events-none"}`}
        />
    );
}

/**
 * Swiggy / Zomato-style expandable and minimizable location preview card.
 * Clicking the preview card or Maximize button opens an Upper Large Map Modal
 * stacked cleanly above any active modal; Minimize collapses to a compact bar.
 */
export default function ExpandableLocationMapCard({
    latitude,
    longitude,
    gpsDistanceMeters = null,
    gpsVerified = null,
    title = "Field Location Pin",
    subtitle = "",
    submittedBy = "",
    timestamp = "",
    compactHeight = 168,
    defaultMinimized = false,
    className = "",
}) {
    const [isMinimized, setIsMinimized] = useState(Boolean(defaultMinimized));
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [copied, setCopied] = useState(false);
    const cardRef = useRef(null);

    const status = useMemo(
        () =>
            resolveGpsLocationStatus({
                check_in_latitude: latitude,
                check_in_longitude: longitude,
                gps_distance_meters: gpsDistanceMeters,
                gps_verified: gpsVerified,
            }),
        [latitude, longitude, gpsDistanceMeters, gpsVerified]
    );

    useEffect(() => {
        if (!cardRef.current || typeof window === "undefined") return;
        try {
            gsap.fromTo(
                cardRef.current,
                { opacity: 0.72, y: 4 },
                { opacity: 1, y: 0, duration: 0.24, ease: "power2.out", clearProps: "transform" }
            );
        } catch {
            // Skip animation cleanly in non-DOM environments
        }
    }, [isMinimized]);

    if (!status.hasCoords) {
        return (
            <div className={`rounded-xl border border-dashed border-slate-200 bg-slate-50/70 px-3.5 py-2.5 text-xs text-slate-500 dark:border-slate-800 dark:bg-slate-900/60 dark:text-slate-400 ${className}`.trim()}>
                <div className="flex items-center gap-2">
                    <FaMapMarkerAlt className="h-3.5 w-3.5 text-slate-400 shrink-0" />
                    <span className="font-medium">No GPS coordinates captured for this entry.</span>
                </div>
            </div>
        );
    }

    const handleCopyCoords = (e) => {
        e?.stopPropagation?.();
        if (typeof navigator === "undefined" || !navigator.clipboard) return;
        navigator.clipboard.writeText(status.coordsText).then(() => {
            setCopied(true);
            setTimeout(() => setCopied(false), 1800);
        }).catch(() => {});
    };

    const metaLine = [submittedBy, timestamp].filter(Boolean).join(" • ");

    return (
        <>
            <div ref={cardRef} className={className}>
                {isMinimized ? (
                    <div className="flex flex-wrap items-center justify-between gap-2.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                        <div className="flex flex-wrap items-center gap-2 min-w-0">
                            <span className={`inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[11px] font-semibold ${status.badgeClass}`}>
                                <span className={`h-1.5 w-1.5 rounded-full ${status.dotClass}`} />
                                {status.label}
                            </span>
                            <span className="font-mono text-xs font-medium text-slate-700 dark:text-slate-300">
                                {status.coordsText}
                            </span>
                            {status.distanceLabel ? (
                                <span className="text-[11px] text-slate-500 dark:text-slate-400">
                                    • {status.distanceLabel}
                                </span>
                            ) : null}
                        </div>

                        <div className="flex items-center gap-1.5 shrink-0">
                            <button
                                type="button"
                                onClick={() => setIsMinimized(false)}
                                aria-label="Show Map"
                                className="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700 cursor-pointer"
                            >
                                <FaMapMarkerAlt className="h-3 w-3 text-indigo-600 dark:text-indigo-400" />
                                <span>Show Map</span>
                            </button>
                            <button
                                type="button"
                                onClick={() => setIsModalOpen(true)}
                                aria-label="Maximize map"
                                className="inline-flex items-center gap-1 rounded-lg bg-indigo-600 px-2.5 py-1 text-[11px] font-semibold text-white transition hover:bg-indigo-500 cursor-pointer"
                            >
                                <FaExpandAlt className="h-2.5 w-2.5" />
                                <span>Maximize</span>
                            </button>
                        </div>
                    </div>
                ) : (
                    <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        {/* Top Compact Bar */}
                        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/80 bg-slate-50/90 px-3.5 py-2 dark:border-slate-800 dark:bg-slate-900/95">
                            <div className="flex flex-wrap items-center gap-2 min-w-0">
                                <span className={`inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[11px] font-semibold ${status.badgeClass}`}>
                                    <span className={`h-1.5 w-1.5 rounded-full ${status.dotClass}`} />
                                    {status.label}
                                </span>
                                {status.distanceLabel ? (
                                    <span className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                        {status.distanceLabel}
                                    </span>
                                ) : null}
                            </div>

                            <div className="flex items-center gap-1.5 shrink-0">
                                <a
                                    href={status.googleMapsUrl}
                                    target="_blank"
                                    rel="noreferrer noopener"
                                    onClick={(e) => e.stopPropagation()}
                                    className="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] font-medium text-slate-600 transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700"
                                >
                                    <span>Maps</span>
                                    <FaExternalLinkAlt className="h-2.5 w-2.5" />
                                </a>
                                <button
                                    type="button"
                                    onClick={(e) => {
                                        e.stopPropagation();
                                        setIsMinimized(true);
                                    }}
                                    title="Minimize map preview"
                                    aria-label="Minimize map"
                                    className="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] font-semibold text-slate-600 transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700 cursor-pointer"
                                >
                                    <FaMinus className="h-2.5 w-2.5" />
                                    <span className="hidden sm:inline">Minimize</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={(e) => {
                                        e.stopPropagation();
                                        setIsModalOpen(true);
                                    }}
                                    title="Maximize in large modal"
                                    aria-label="Maximize map"
                                    className="inline-flex items-center gap-1 rounded-lg bg-indigo-600 px-2.5 py-1 text-[11px] font-semibold text-white shadow-2xs transition hover:bg-indigo-500 cursor-pointer"
                                >
                                    <FaExpandAlt className="h-2.5 w-2.5" />
                                    <span>Maximize</span>
                                </button>
                            </div>
                        </div>

                        {/* Swiggy / Zomato Style Interactive Mini-Map Preview */}
                        <div
                            role="button"
                            tabIndex={0}
                            onClick={() => setIsModalOpen(true)}
                            onKeyDown={(e) => {
                                if (e.key === "Enter" || e.key === " ") {
                                    e.preventDefault();
                                    setIsModalOpen(true);
                                }
                            }}
                            aria-label={`${title} — Tap to expand map`}
                            className="group relative w-full cursor-pointer overflow-hidden bg-slate-100 dark:bg-slate-950 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                            style={{ height: `${compactHeight}px` }}
                        >
                            <MapViewportRenderer
                                latitude={status.latitude}
                                longitude={status.longitude}
                                zoom={16}
                                interactive={false}
                                title={title}
                            />

                            {/* Swiggy/Zomato Floating Bottom Overlay Card */}
                            <div className="pointer-events-none absolute inset-x-3 bottom-2.5 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200/90 bg-white/95 px-3 py-2 shadow-md backdrop-blur-md transition group-hover:border-indigo-300 dark:border-slate-700 dark:bg-slate-900/95">
                                <div className="flex items-center gap-2.5 min-w-0">
                                    <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-indigo-600 text-white shadow-xs">
                                        <FaMapMarkerAlt className="h-3.5 w-3.5" />
                                    </span>
                                    <div className="min-w-0">
                                        <p className="truncate text-xs font-bold text-slate-900 dark:text-white">
                                            {subtitle || title}
                                        </p>
                                        <p className="truncate font-mono text-[11px] text-slate-500 dark:text-slate-400">
                                            {status.coordsText}
                                        </p>
                                    </div>
                                </div>

                                <span className="inline-flex shrink-0 items-center gap-1 rounded-lg bg-indigo-50 px-2.5 py-1 text-[11px] font-semibold text-indigo-700 transition group-hover:bg-indigo-600 group-hover:text-white dark:bg-indigo-950/70 dark:text-indigo-300">
                                    <span>Tap to expand</span>
                                    <FaExpandAlt className="h-2.5 w-2.5" />
                                </span>
                            </div>
                        </div>
                    </div>
                )}
            </div>

            {/* Upper Large Map Modal (opens above submission modals safely) */}
            <Modal
                show={isModalOpen}
                onClose={() => setIsModalOpen(false)}
                maxWidth="5xl"
                zindex={9999}
                flush={true}
            >
                <div className="flex flex-col overflow-hidden bg-white dark:bg-slate-900">
                    {/* Upper Modal Header */}
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-3.5 dark:border-slate-800">
                        <div className="flex items-center gap-3 min-w-0">
                            <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 dark:bg-indigo-950/60 dark:text-indigo-400">
                                <FaMapMarkerAlt className="h-4 w-4" />
                            </span>
                            <div className="min-w-0">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h3 className="truncate text-base font-bold text-slate-900 dark:text-white">
                                        {title}
                                    </h3>
                                    <span className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-semibold ${status.badgeClass}`}>
                                        <span className={`h-1.5 w-1.5 rounded-full ${status.dotClass}`} />
                                        {status.label}
                                    </span>
                                </div>
                                <p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">
                                    {metaLine || subtitle || `GPS Coordinates: ${status.coordsText}`}
                                </p>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-2 shrink-0">
                            <button
                                type="button"
                                onClick={handleCopyCoords}
                                className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700 cursor-pointer"
                            >
                                {copied ? <FaCheck className="h-3 w-3 text-emerald-500" /> : <FaCopy className="h-3 w-3" />}
                                <span>{copied ? "Copied" : "Copy Coords"}</span>
                            </button>

                            <a
                                href={status.googleMapsUrl}
                                target="_blank"
                                rel="noreferrer noopener"
                                className="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-indigo-500"
                            >
                                <span>Open in Google Maps</span>
                                <FaExternalLinkAlt className="h-3 w-3" />
                            </a>

                            <button
                                type="button"
                                onClick={() => setIsModalOpen(false)}
                                title="Minimize back to compact card"
                                className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700 cursor-pointer"
                            >
                                <FaCompressAlt className="h-3 w-3" />
                                <span>Minimize</span>
                            </button>

                            <button
                                type="button"
                                onClick={() => setIsModalOpen(false)}
                                aria-label="Close expanded map modal"
                                className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-800 dark:hover:text-slate-200 cursor-pointer"
                            >
                                <FaTimes className="h-3.5 w-3.5" />
                            </button>
                        </div>
                    </div>

                    {/* Large Interactive Map Area */}
                    <div className="relative h-[62vh] min-h-[380px] w-full bg-slate-100 dark:bg-slate-950">
                        <MapViewportRenderer
                            latitude={status.latitude}
                            longitude={status.longitude}
                            zoom={17}
                            interactive={true}
                            title={`${title} — Expanded Map`}
                        />

                        {/* Swiggy/Zomato Bottom Info Overlay */}
                        <div className="pointer-events-none absolute inset-x-4 bottom-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200/90 bg-white/95 px-4 py-3 shadow-lg backdrop-blur-md dark:border-slate-700 dark:bg-slate-900/95">
                            <div className="min-w-0">
                                <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                                    Pinned Coordinates
                                </p>
                                <p className="mt-0.5 font-mono text-sm font-bold text-slate-900 dark:text-white">
                                    {status.coordsText}
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-2 text-xs">
                                {status.distanceLabel ? (
                                    <span className="rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 font-semibold text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                        {status.distanceLabel}
                                    </span>
                                ) : null}
                                {submittedBy ? (
                                    <span className="rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 font-medium text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                        {submittedBy}
                                    </span>
                                ) : null}
                            </div>
                        </div>
                    </div>
                </div>
            </Modal>
        </>
    );
}

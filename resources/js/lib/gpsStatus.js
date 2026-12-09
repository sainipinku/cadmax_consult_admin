/**
 * Shared GPS coordinate normalization, geofence verification status,
 * and embed/external map URL builders across construction modules.
 */

export const DEFAULT_GEOFENCE_RADIUS_METERS = 150;

export function parseCoordinate(value) {
    if (value === null || value === undefined || value === "") {
        return null;
    }
    const numeric = Number(value);
    return Number.isFinite(numeric) ? numeric : null;
}

export function buildGoogleMapsUrl(latitude, longitude) {
    return `https://www.google.com/maps?q=${encodeURIComponent(`${latitude},${longitude}`)}`;
}

export function buildOpenStreetMapEmbedUrl(latitude, longitude, delta = 0.008) {
    const minLng = longitude - delta;
    const maxLng = longitude + delta;
    const minLat = latitude - delta;
    const maxLat = latitude + delta;

    return `https://www.openstreetmap.org/export/embed.html?bbox=${encodeURIComponent(minLng)}%2C${encodeURIComponent(minLat)}%2C${encodeURIComponent(maxLng)}%2C${encodeURIComponent(maxLat)}&layer=mapnik&marker=${encodeURIComponent(latitude)}%2C${encodeURIComponent(longitude)}`;
}

export function formatDistanceLabel(distanceMeters) {
    if (distanceMeters === null || distanceMeters === undefined || distanceMeters === "") {
        return null;
    }
    const numeric = Number(distanceMeters);
    if (!Number.isFinite(numeric)) {
        return null;
    }
    if (numeric >= 1000) {
        return `${(numeric / 1000).toFixed(2)} km from site`;
    }
    return `${Math.round(numeric)}m from site`;
}

/**
 * Computes honest GPS verification status from a visit / submission record.
 * Never claims "Geofence Verified" unless distance telemetry confirms <= 150m.
 */
export function resolveGpsLocationStatus(record = {}, radiusMeters = DEFAULT_GEOFENCE_RADIUS_METERS) {
    const rawLat = parseCoordinate(record?.check_in_latitude ?? record?.latitude);
    const rawLng = parseCoordinate(record?.check_in_longitude ?? record?.longitude);

    const hasCoords =
        rawLat !== null &&
        rawLng !== null &&
        rawLat >= -90 &&
        rawLat <= 90 &&
        rawLng >= -180 &&
        rawLng <= 180;

    const distanceMeters = parseCoordinate(record?.gps_distance_meters);
    const distanceLabel = formatDistanceLabel(distanceMeters);
    const isGeofenceVerified = hasCoords && distanceMeters !== null && distanceMeters <= radiusMeters;

    if (!hasCoords) {
        return {
            hasCoords: false,
            latitude: null,
            longitude: null,
            coordsText: null,
            distanceMeters,
            distanceLabel: null,
            isGeofenceVerified: false,
            label: "No GPS Logged",
            shortLabel: "No GPS",
            tone: "slate",
            badgeClass: "border border-slate-200 bg-slate-100 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-400",
            dotClass: "bg-slate-400",
            googleMapsUrl: null,
            openStreetMapEmbedUrl: null,
        };
    }

    const label = isGeofenceVerified ? "Geofence Verified" : "Location Logged";
    const shortLabel = isGeofenceVerified ? "Geofence Verified" : "Location Logged";
    const badgeClass = isGeofenceVerified
        ? "border border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300"
        : "border border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-800 dark:bg-sky-950/50 dark:text-sky-300";
    const dotClass = isGeofenceVerified ? "bg-emerald-500" : "bg-sky-500";

    return {
        hasCoords: true,
        latitude: rawLat,
        longitude: rawLng,
        coordsText: `${rawLat.toFixed(6)}, ${rawLng.toFixed(6)}`,
        distanceMeters,
        distanceLabel,
        isGeofenceVerified,
        label,
        shortLabel,
        tone: isGeofenceVerified ? "emerald" : "sky",
        badgeClass,
        dotClass,
        googleMapsUrl: buildGoogleMapsUrl(rawLat, rawLng),
        openStreetMapEmbedUrl: buildOpenStreetMapEmbedUrl(rawLat, rawLng),
    };
}

const IMAGE_EXTENSIONS = new Set([
    "jpg",
    "jpeg",
    "png",
    "webp",
    "gif",
    "bmp",
    "tif",
    "tiff",
    "heic",
    "heif",
    "avif",
]);

function safeRoute(name, params) {
    try {
        if (typeof route === "function") {
            return route(name, params);
        }
    } catch {
        // Fallback when route is unavailable in tests/SSR
    }
    return null;
}

export function normalizeStoragePath(rawPath) {
    if (!rawPath) return null;
    const str = String(rawPath).trim();
    if (!str) return null;
    if (/^(https?:|\/)/i.test(str)) {
        return str;
    }
    return `/storage/${str.replace(/^\/+/, "")}`;
}

export function resolveDocumentUrl(doc, fallbackPath = null, routeName = null) {
    if (doc?.file_path) {
        return normalizeStoragePath(doc.file_path);
    }
    if (doc?.signed_view_url) {
        return doc.signed_view_url;
    }
    if (doc?.id && routeName) {
        const named = safeRoute(routeName, doc.id);
        if (named) return named;
    }
    if (doc?.path) {
        return normalizeStoragePath(doc.path);
    }
    return normalizeStoragePath(fallbackPath);
}

export function isImageDocument(doc, url = null) {
    const mime = String(doc?.mime_type || "").toLowerCase();
    if (mime.startsWith("image/") && !mime.includes("svg")) {
        return true;
    }

    const candidates = [doc?.original_name, doc?.file_name, doc?.path, url]
        .filter(Boolean)
        .map((val) => String(val).split(/[?#]/)[0].toLowerCase());

    return candidates.some((candidate) => {
        const dotIdx = candidate.lastIndexOf(".");
        if (dotIdx === -1) return false;
        return IMAGE_EXTENSIONS.has(candidate.slice(dotIdx + 1));
    });
}

import { useEffect, useState } from "react";

/**
 * Shared light/dark mode hook that defaults fresh sessions to crisp Light Mode
 * unless the user has explicitly toggled Dark Mode in localStorage.
 */
export function useInitialDarkMode() {
    const [darkMode, setDarkMode] = useState(
        () => typeof window !== "undefined" && localStorage.theme === "dark"
    );

    useEffect(() => {
        const root = window.document.documentElement;
        if (darkMode) {
            root.classList.add("dark");
            localStorage.setItem("theme", "dark");
        } else {
            root.classList.remove("dark");
            localStorage.setItem("theme", "light");
        }
    }, [darkMode]);

    return [darkMode, setDarkMode];
}

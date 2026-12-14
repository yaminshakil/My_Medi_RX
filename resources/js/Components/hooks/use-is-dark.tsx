import { useEffect, useState } from "react";

/**
 * Tracks whether the page is currently in dark mode (the `dark` class on <html>),
 * for widgets that are themed in JavaScript rather than CSS.
 */
export function useIsDark(): boolean {
    const [isDark, setIsDark] = useState(() =>
        typeof document !== "undefined"
            ? document.documentElement.classList.contains("dark")
            : false,
    );

    useEffect(() => {
        const root = document.documentElement;
        const observer = new MutationObserver(() =>
            setIsDark(root.classList.contains("dark")),
        );
        observer.observe(root, {
            attributes: true,
            attributeFilter: ["class"],
        });

        return () => observer.disconnect();
    }, []);

    return isDark;
}

import "../css/app.css";
import "./bootstrap";

import { createInertiaApp, router } from "@inertiajs/react";
import { resolvePageComponent } from "laravel-vite-plugin/inertia-helpers";
import { createRoot } from "react-dom/client";
import GlobalPostNotifications from "./Components/GlobalPostNotifications";
import { initializeTheme } from "./Components/hooks/use-appearance";
import ThemeBridge from "./Components/theme/ThemeBridge";

// React Toastify CSS (if used)
import "react-toastify/dist/ReactToastify.css";
import { configureEcho } from "@laravel/echo-react";
import "react-calendar/dist/Calendar.css"; // Import default styles
import "react-datetime-picker/dist/DateTimePicker.css";

import axios from "axios";

axios.defaults.withCredentials = true;
axios.defaults.headers.common["X-Requested-With"] = "XMLHttpRequest";

configureEcho({
    broadcaster: "pusher",
});

const appName = import.meta.env.VITE_APP_NAME || "Laravel";

// Preloaded pages contain the signed-in user's details. Drop them whenever the
// user changes, so the next person to log in never sees the previous user's page.
let signedInUserId: number | null | undefined;

router.on("navigate", ({ detail: { page } }) => {
    const { user } = (page.props.auth ?? {}) as {
        user?: { id: number } | null;
    };
    const userId = user?.id ?? null;

    if (signedInUserId !== undefined && userId !== signedInUserId) {
        router.flushAll();
    }

    signedInUserId = userId;
});

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.tsx`,
            import.meta.glob("./Pages/**/*.tsx"),
        ),
    setup({ el, App, props }) {
        const root = createRoot(el);

        root.render(
            <ThemeBridge>
                <App {...props} />
                <GlobalPostNotifications />
            </ThemeBridge>,
        );
    },
    progress: {
        color: "#3b82f6",
    },
});

// Apply the saved light/dark/system choice and follow OS changes when on "system".
initializeTheme();

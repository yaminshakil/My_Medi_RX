import { useIsDark } from "@/Components/hooks/use-is-dark";
import { createTheme, ThemeProvider } from "@mui/material/styles";
import { ConfigProvider, theme as antdTheme } from "antd";
import { type PropsWithChildren, useMemo } from "react";
import ChartThemeSync from "./ChartThemeSync";

/**
 * Gives the MUI data tables, Ant Design selects and Chart.js charts the same
 * light/dark colors as the rest of the app.
 */
export default function ThemeBridge({ children }: PropsWithChildren) {
    const isDark = useIsDark();

    const theme = useMemo(
        () =>
            createTheme({
                palette: {
                    mode: isDark ? "dark" : "light",
                    primary: { main: isDark ? "#7fb1f2" : "#1d5fbf" },
                    background: isDark
                        ? { default: "#141b2b", paper: "#1a2233" }
                        : { default: "#f7f9fc", paper: "#ffffff" },
                    text: isDark
                        ? { primary: "#eef2f8", secondary: "#b3bdcc" }
                        : { primary: "#1b2436", secondary: "#55607a" },
                    divider: isDark ? "#2d3749" : "#e2e7ef",
                },
                typography: { fontFamily: "inherit" },
                shape: { borderRadius: 10 },
            }),
        [isDark],
    );

    const antdConfig = useMemo(
        () => ({
            algorithm: isDark
                ? antdTheme.darkAlgorithm
                : antdTheme.defaultAlgorithm,
            token: {
                colorPrimary: isDark ? "#7fb1f2" : "#1d5fbf",
                colorBgContainer: isDark ? "#1a2233" : "#ffffff",
                colorBgElevated: isDark ? "#1e2739" : "#ffffff",
                colorBorder: isDark ? "#38435a" : "#d5dce8",
                colorText: isDark ? "#eef2f8" : "#1b2436",
                colorTextPlaceholder: isDark ? "#9aa6b8" : "#6b7487",
                borderRadius: 8,
                fontFamily: "inherit",
            },
        }),
        [isDark],
    );

    return (
        <ThemeProvider theme={theme}>
            <ConfigProvider theme={antdConfig}>
                <ChartThemeSync />
                {children}
            </ConfigProvider>
        </ThemeProvider>
    );
}

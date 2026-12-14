import { useIsDark } from "@/Components/hooks/use-is-dark";
import { Chart } from "chart.js";
import { useEffect } from "react";

/**
 * Keeps Chart.js axis labels, grid lines and legends readable in both themes,
 * and redraws charts already on screen when the theme changes.
 */
export default function ChartThemeSync() {
    const isDark = useIsDark();

    useEffect(() => {
        Chart.defaults.color = isDark ? "#b8c2d3" : "#4b5670";
        Chart.defaults.borderColor = isDark
            ? "rgba(148, 163, 184, 0.18)"
            : "rgba(100, 116, 139, 0.16)";
        Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;

        Object.values(Chart.instances).forEach((chart) => {
            const scales = chart.options.scales ?? {};
            Object.values(scales).forEach((scale) => {
                if (!scale) {
                    return;
                }
                scale.ticks = { ...scale.ticks, color: Chart.defaults.color };
                scale.grid = {
                    ...scale.grid,
                    color: Chart.defaults.borderColor,
                };
                if (scale.title) {
                    scale.title.color = Chart.defaults.color;
                }
            });
            chart.update("none");
        });
    }, [isDark]);

    return null;
}

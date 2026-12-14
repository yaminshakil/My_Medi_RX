/**
 * Regenerates resources/css/dark-compat.css: `npm run theme:dark-compat`.
 *
 * Scans the React pages for hard-coded Tailwind color classes (bg-white,
 * text-gray-700, bg-blue-50, ...) and writes a dark-mode replacement for each
 * one, so pages written for light mode stay readable in dark mode.
 *
 * Rules use `:where(.dark)` so they have the same specificity as the utility
 * they replace: they win over it (they come later in the utilities layer) but
 * lose to any explicit `dark:` class. Prefer theme tokens (bg-card,
 * text-foreground, text-muted-foreground, border-border) in new code.
 */
import { readdirSync, readFileSync, statSync, writeFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

const here = dirname(fileURLToPath(import.meta.url));
const sourceRoot = join(here, "..", "js");

const NEUTRALS = new Set(["gray", "slate", "zinc", "neutral", "stone"]);
const HUES = ["red", "orange", "amber", "yellow", "lime", "green", "emerald", "teal", "cyan", "sky", "blue", "indigo", "violet", "purple", "fuchsia", "pink", "rose"];
const FAMILIES = [...NEUTRALS, ...HUES].sort().join("|");

const tokenPattern = new RegExp(
    String.raw`(?<![\w:/\[-])((?:[a-z-]+:)*)` +
        String.raw`(bg|text|border|border-[trblxy]|divide|ring|from|via|to|placeholder|outline)-` +
        String.raw`(white|black|(?:${FAMILIES})-(?:50|[1-9]00|950)|\[var\(--base-color\)\])` +
        String.raw`(?:/(\d{1,3}))?(?![\w-])`,
    "g",
);

const PSEUDO = {
    hover: ":hover",
    focus: ":focus",
    "focus-visible": ":focus-visible",
    "focus-within": ":focus-within",
    active: ":active",
    disabled: ":disabled",
    placeholder: "::placeholder",
    first: ":first-child",
    last: ":last-child",
    odd: ":nth-child(odd)",
    even: ":nth-child(even)",
};

const theme = (name) => `--theme(--color-${name})`;
const isBackground = (prop) => ["bg", "from", "via", "to"].includes(prop);
const isText = (prop) => prop === "text" || prop === "placeholder";
const isLine = (prop) => prop.startsWith("border") || ["divide", "ring", "outline"].includes(prop);

function neutral(prop, shade) {
    if (isBackground(prop)) {
        return { white: "var(--card)", 50: "oklch(0.185 0.021 262)", 100: "var(--muted)", 200: "oklch(0.3 0.025 262)", 300: "oklch(0.36 0.025 262)", 400: "oklch(0.45 0.022 262)" }[shade];
    }
    if (isText(prop)) {
        return { black: "var(--foreground)", 950: "var(--foreground)", 900: "var(--foreground)", 800: "var(--foreground)", 700: "oklch(0.9 0.01 250)", 600: "oklch(0.82 0.015 255)", 500: "var(--muted-foreground)", 400: "oklch(0.68 0.02 255)" }[shade];
    }
    if (isLine(prop)) {
        return { white: "var(--border)", 50: "var(--border)", 100: "var(--border)", 200: "var(--border)", 300: "var(--input)", 400: "oklch(0.45 0.022 262)", black: "var(--foreground)" }[shade];
    }
    return undefined;
}

function hue(prop, family, shade) {
    const mid = theme(`${family}-500`);
    if (isBackground(prop)) {
        const amount = { 50: 12, 100: 18, 200: 28 }[shade];
        return amount && `color-mix(in oklch, ${mid} ${amount}%, var(--card))`;
    }
    if (isText(prop)) {
        if (shade === "600") return theme(`${family}-400`);
        if (["700", "800", "900", "950"].includes(shade)) return theme(`${family}-300`);
        return undefined;
    }
    if (isLine(prop)) {
        const amount = { 50: 30, 100: 35, 200: 42, 300: 50 }[shade];
        return amount && `color-mix(in oklch, ${mid} ${amount}%, var(--card))`;
    }
    return undefined;
}

function replacement(prop, color) {
    if (color === "[var(--base-color)]") {
        return prop === "text" || prop.startsWith("border") ? "var(--base-color-text)" : undefined;
    }
    if (color === "white" || color === "black") return neutral(prop, color);
    const cut = color.lastIndexOf("-");
    const family = color.slice(0, cut);
    const shade = color.slice(cut + 1);
    return NEUTRALS.has(family) ? neutral(prop, shade) : hue(prop, family, shade);
}

const DECLARATION = {
    bg: "background-color: {v}",
    text: "color: {v}",
    placeholder: "color: {v}",
    border: "border-color: {v}",
    "border-t": "border-top-color: {v}",
    "border-b": "border-bottom-color: {v}",
    "border-l": "border-left-color: {v}",
    "border-r": "border-right-color: {v}",
    "border-x": "border-left-color: {v}; border-right-color: {v}",
    "border-y": "border-top-color: {v}; border-bottom-color: {v}",
    ring: "--tw-ring-color: {v}",
    outline: "outline-color: {v}",
    from: "--tw-gradient-from: {v}",
    via: "--tw-gradient-via: {v}",
    to: "--tw-gradient-to: {v}",
};

const escapeClass = (cls) => cls.replace(/([^a-zA-Z0-9_-])/g, "\\$1");

function* sourceFiles(dir) {
    for (const entry of readdirSync(dir)) {
        const path = join(dir, entry);
        if (statSync(path).isDirectory()) yield* sourceFiles(path);
        else if (/\.(tsx|jsx|ts)$/.test(entry)) yield path;
    }
}

const rules = new Map();
let fileCount = 0;
for (const file of sourceFiles(sourceRoot)) {
    fileCount++;
    for (const [, variants, prop, color, alpha] of readFileSync(file, "utf8").matchAll(tokenPattern)) {
        const variantList = variants.split(":").filter(Boolean);
        if (variantList.some((v) => v === "dark" || (!(v in PSEUDO) && v !== "group-hover"))) continue;

        let value = replacement(prop, color);
        if (!value) continue;
        if (alpha) value = `color-mix(in oklch, ${value} ${alpha}%, transparent)`;

        const cls = `${variants}${prop}-${color}${alpha ? `/${alpha}` : ""}`;
        let selector = `.${escapeClass(cls)}`;
        for (const v of variantList) {
            selector = v === "group-hover" ? `:where(.group:hover) ${selector}` : selector + PSEUDO[v];
        }
        if (prop === "placeholder" && !selector.includes("::placeholder")) selector += "::placeholder";

        let declaration;
        if (prop === "divide") {
            selector += " > :not(:last-child)";
            declaration = `border-color: ${value}`;
        } else {
            declaration = DECLARATION[prop].replaceAll("{v}", value);
        }
        rules.set(`:where(.dark) ${selector}`, declaration);
    }
}

const output = [
    "/*",
    " * Dark-mode replacements for hard-coded Tailwind colors used in the pages.",
    " * GENERATED by generate-dark-compat.mjs (`npm run theme:dark-compat`): do not edit by hand.",
    " * New code should use the theme tokens (bg-card, text-foreground, text-muted-foreground,",
    " * border-border...) or explicit dark: classes, which always take precedence over these rules.",
    " */",
    "@layer utilities {",
    ...[...rules.keys()].sort().map((selector) => `    ${selector} { ${rules.get(selector)}; }`),
    "}",
    "",
];
writeFileSync(join(here, "dark-compat.css"), output.join("\n"));
console.log(`dark-compat.css: ${rules.size} rules from ${fileCount} files`);

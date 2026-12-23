import StreetMap from "@/Components/patient/street-map";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { type BreadcrumbItem } from "@/types";
import { router, useForm, usePoll } from "@inertiajs/react";
import { Head } from "@inertiajs/react";
import { Hospital, MapPin, Phone, Siren } from "lucide-react";
import { type FormEvent, useState } from "react";

type BloodGroupOption = {
    value: string;
    label: string;
};

type ComponentOption = {
    value: string;
    label: string;
    shelf_life_days: number;
};

type UrgencyOption = {
    value: string;
    label: string;
};

type Availability = Record<string, Record<string, number>>;

type BloodBank = {
    id: number;
    name: string;
    address: string | null;
    phone: string | null;
    latitude: number | string | null;
    longitude: number | string | null;
    availability: Availability;
};

type AcceptedDonor = {
    id: number;
    name: string;
    phone: string | null;
    blood_group: string;
    distance_km: number;
};

type PatientRequest = {
    id: number;
    reference: string;
    hospital: string | null;
    blood_group: string;
    component: string;
    units_needed: number;
    status: string;
    donors_notified_count: number;
    broadcast_at: string;
    donors: AcceptedDonor[];
};

type DonorProfile = {
    id: number;
    name: string;
    phone: string;
    blood_group: string;
    city: string | null;
    is_verified: boolean;
    is_available: boolean;
};

type PageProps = {
    banks: BloodBank[];
    requests: PatientRequest[];
    donor: DonorProfile | null;
    options: {
        groups: BloodGroupOption[];
        components: ComponentOption[];
        urgencies: UrgencyOption[];
    };
    defaults: {
        radius_km: number;
        max_radius_km: number;
    };
    flash?: {
        success?: string | null;
        error?: string | null;
    };
};

type EmergencyForm = {
    hospital_id: string;
    blood_group: string;
    component: string;
    units_needed: string;
    urgency: string;
    radius_km: string;
    note: string;
};

type DonorForm = {
    name: string;
    phone: string;
    blood_group: string;
    latitude: string;
    longitude: string;
    city: string;
    last_donated_at: string;
    consent: boolean;
};

type Position = { latitude: number; longitude: number };

/** Straight-line distance in kilometres; null for a bank without a location. */
function kilometres(bank: BloodBank, from: Position): number | null {
    if (bank.latitude === null || bank.longitude === null) {
        return null;
    }

    const radians = (degrees: number) => (degrees * Math.PI) / 180;
    const up = radians(Number(bank.latitude) - from.latitude);
    const across = radians(Number(bank.longitude) - from.longitude);
    const half =
        Math.sin(up / 2) ** 2 +
        Math.cos(radians(from.latitude)) *
            Math.cos(radians(Number(bank.latitude))) *
            Math.sin(across / 2) ** 2;

    return 12742 * Math.asin(Math.sqrt(half));
}

function byDistance(banks: BloodBank[], from: Position): BloodBank[] {
    return [...banks].sort(
        (a, b) =>
            (kilometres(a, from) ?? Infinity) -
            (kilometres(b, from) ?? Infinity),
    );
}

/** Bangla for the fixed choices the server names in English. */
const BANGLA_LABELS: Record<string, string> = {
    "Whole blood": "পুরো রক্ত",
    "Packed red cells": "লোহিত কণিকা",
    Platelets: "প্লাটিলেট",
    Plasma: "প্লাজমা",
    Critical: "খুব জরুরি",
    Urgent: "জরুরি",
    Standard: "সাধারণ",
    open: "চলছে",
    fulfilled: "রক্ত পাওয়া গেছে",
    cancelled: "বাতিল",
    expired: "সময় শেষ",
};

export default function Index({
    banks,
    requests,
    donor,
    options,
    defaults,
    flash,
}: PageProps) {
    const { t, number } = useText();
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t("Blood bank", "ব্লাড ব্যাংক"), href: "/patient/blood-bank" },
    ];

    usePoll(30_000, { only: ["banks", "requests"] });

    const [selectedBankId, setSelectedBankId] = useState<number | null>(
        banks[0]?.id ?? null,
    );
    const { data, setData, post, processing, errors } = useForm<EmergencyForm>({
        hospital_id: banks[0] ? String(banks[0].id) : "",
        blood_group: options.groups[0]?.value ?? "",
        component: options.components[1]?.value ?? "",
        units_needed: "1",
        urgency: options.urgencies[1]?.value ?? "",
        radius_km: String(defaults.radius_km),
        note: "",
    });
    const donorForm = useForm<DonorForm>({
        name: "",
        phone: "",
        blood_group: options.groups[0]?.value ?? "",
        latitude: "",
        longitude: "",
        city: "",
        last_donated_at: "",
        consent: false,
    });
    const [you, setYou] = useState<Position | null>(null);
    const [nearestError, setNearestError] = useState(false);
    const [locationError, setLocationError] = useState<string | null>(null);

    const selectedBank =
        banks.find((bank) => bank.id === selectedBankId) ?? banks[0] ?? null;
    const pageFlash = flash;

    const submitEmergencyRequest = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post(route("patient.blood-bank.emergency.store"), {
            preserveScroll: true,
        });
    };

    const submitDonorProfile = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        donorForm.post(route("patient.blood-bank.donor-profile.store"), {
            preserveScroll: true,
        });
    };

    const useCurrentLocation = () => {
        if (!navigator.geolocation) {
            setLocationError(
                t(
                    "Location access is not available in this browser.",
                    "এই ব্রাউজারে অবস্থান জানা যায় না।",
                ),
            );
            return;
        }

        navigator.geolocation.getCurrentPosition(
            ({ coords }) => {
                donorForm.setData("latitude", String(coords.latitude));
                donorForm.setData("longitude", String(coords.longitude));
                setLocationError(null);
            },
            () =>
                setLocationError(
                    t(
                        "Could not read your location. Enter your coordinates manually.",
                        "আপনার অবস্থান জানা যায়নি। নিজে লিখে দিন।",
                    ),
                ),
        );
    };

    const selectBank = (bank: BloodBank) => {
        setSelectedBankId(bank.id);
        setData("hospital_id", String(bank.id));
    };

    const showNearestFirst = () => {
        if (!navigator.geolocation) {
            setNearestError(true);
            return;
        }

        navigator.geolocation.getCurrentPosition(
            ({ coords }) => {
                const here = {
                    latitude: coords.latitude,
                    longitude: coords.longitude,
                };
                const [nearest] = byDistance(banks, here);

                setNearestError(false);
                setYou(here);

                if (nearest) {
                    selectBank(nearest);
                }
            },
            () => setNearestError(true),
        );
    };

    const shownBanks = you ? byDistance(banks, you) : banks;
    const located = banks.filter(
        (bank) => bank.latitude !== null && bank.longitude !== null,
    );
    const mapCenter = located.find(({ id }) => id === selectedBank?.id);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head
                title={t(
                    "Blood bank & donor network",
                    "ব্লাড ব্যাংক ও রক্তদাতা",
                )}
            />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <section className="rounded-xl bg-rose-700 p-6 text-white md:p-8">
                    <p className="text-sm font-medium text-rose-100">
                        {t(
                            "Blood bank & donor network",
                            "ব্লাড ব্যাংক ও রক্তদাতা",
                        )}
                    </p>
                    <h1 className="mt-2 text-2xl font-semibold md:text-3xl">
                        {t(
                            "Find nearby blood. Request help fast.",
                            "কাছের রক্ত খুঁজুন। দ্রুত সাহায্য চান।",
                        )}
                    </h1>
                    <p className="mt-2 max-w-2xl text-sm text-rose-100">
                        {t(
                            "Check live availability at registered blood banks or send an emergency alert to compatible donors nearby.",
                            "নিবন্ধিত ব্লাড ব্যাংকে এখন কী রক্ত আছে দেখুন, অথবা কাছের মিল থাকা রক্তদাতাদের জরুরি বার্তা পাঠান।",
                        )}
                    </p>
                </section>

                {pageFlash?.success && (
                    <div
                        role="status"
                        className="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900"
                    >
                        {pageFlash.success}
                    </div>
                )}
                {pageFlash?.error && (
                    <div
                        role="alert"
                        className="rounded-lg border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900"
                    >
                        {pageFlash.error}
                    </div>
                )}

                <div className="grid gap-6 xl:grid-cols-[minmax(0,1.4fr)_minmax(20rem,0.8fr)]">
                    <section className="flex flex-col gap-4">
                        <div className="flex items-center justify-between gap-3">
                            <div>
                                <h2 className="text-xl font-semibold text-foreground">
                                    {t(
                                        "Blood bank directory",
                                        "ব্লাড ব্যাংকের তালিকা",
                                    )}
                                </h2>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {t(
                                        "Availability refreshes automatically every 30 seconds.",
                                        "প্রতি ৩০ সেকেন্ডে নিজে থেকে হালনাগাদ হয়।",
                                    )}
                                </p>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={showNearestFirst}
                            >
                                <MapPin className="size-4" aria-hidden="true" />
                                {t("Nearest first", "কাছেরটি আগে")}
                            </Button>
                        </div>

                        {nearestError && (
                            <p role="alert" className="text-sm text-rose-700">
                                {t(
                                    "Your location could not be read. Allow location for this website and try again.",
                                    "আপনার অবস্থান জানা যায়নি। এই ওয়েবসাইটকে লোকেশনের অনুমতি দিয়ে আবার চেষ্টা করুন।",
                                )}
                            </p>
                        )}

                        {banks.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-sidebar-border p-8 text-center">
                                <Hospital
                                    className="mx-auto size-8 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <p className="mt-3 font-medium text-foreground">
                                    {t(
                                        "No blood banks are listed yet.",
                                        "এখনো কোনো ব্লাড ব্যাংক নেই।",
                                    )}
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {t(
                                        "Hospital staff need to assign a storage unit to an approved hospital before it appears here.",
                                        "হাসপাতাল অনুমোদিত হয়ে রক্ত সংরক্ষণ যোগ করলে এখানে দেখা যাবে।",
                                    )}
                                </p>
                            </div>
                        ) : (
                            <>
                                <div className="grid gap-3 md:grid-cols-2">
                                    {shownBanks.map((bank) => (
                                        <article
                                            key={bank.id}
                                            className={`rounded-xl border bg-card p-4 transition hover:border-rose-300 hover:shadow-sm ${
                                                selectedBank?.id === bank.id
                                                    ? "border-rose-500 ring-1 ring-rose-500"
                                                    : "border-sidebar-border/70"
                                            }`}
                                        >
                                            <span className="flex items-start justify-between gap-3">
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        selectBank(bank)
                                                    }
                                                    aria-pressed={
                                                        selectedBank?.id ===
                                                        bank.id
                                                    }
                                                    className="text-left"
                                                >
                                                    <span className="font-semibold text-foreground">
                                                        {bank.name}
                                                    </span>
                                                    <span className="mt-1 flex items-start gap-1.5 text-sm text-muted-foreground">
                                                        <MapPin
                                                            className="mt-0.5 size-4 shrink-0"
                                                            aria-hidden="true"
                                                        />
                                                        {bank.address ??
                                                            t(
                                                                "Address unavailable",
                                                                "ঠিকানা নেই",
                                                            )}
                                                        {you &&
                                                            kilometres(
                                                                bank,
                                                                you,
                                                            ) !== null &&
                                                            ` · ${number(Number(kilometres(bank, you)!.toFixed(1)))} ${t("km", "কিমি")}`}
                                                    </span>
                                                </button>
                                                {bank.phone && (
                                                    <a
                                                        href={`tel:${bank.phone}`}
                                                        aria-label={`${t("Call", "কল")} ${bank.name}`}
                                                        className="inline-flex shrink-0 items-center gap-1 rounded-md bg-emerald-50 px-2.5 py-1.5 text-sm font-medium text-emerald-800 hover:bg-emerald-100"
                                                    >
                                                        <Phone
                                                            className="size-4"
                                                            aria-hidden="true"
                                                        />
                                                        {t("Call", "কল")}
                                                    </a>
                                                )}
                                            </span>
                                            <button
                                                type="button"
                                                onClick={() => selectBank(bank)}
                                                className="mt-1 py-2 text-xs text-muted-foreground hover:text-rose-700"
                                            >
                                                {t(
                                                    "View live stock and map",
                                                    "এখনকার মজুদ ও মানচিত্র দেখুন",
                                                )}
                                            </button>
                                        </article>
                                    ))}
                                </div>

                                {selectedBank && (
                                    <div className="grid gap-4 lg:grid-cols-2">
                                        <div className="overflow-hidden rounded-xl border border-sidebar-border/70 bg-card">
                                            {mapCenter ? (
                                                <StreetMap
                                                    center={{
                                                        latitude: Number(
                                                            mapCenter.latitude,
                                                        ),
                                                        longitude: Number(
                                                            mapCenter.longitude,
                                                        ),
                                                    }}
                                                    you={you ?? undefined}
                                                    places={located.map(
                                                        (bank) => ({
                                                            id: String(bank.id),
                                                            name: bank.name,
                                                            latitude: Number(
                                                                bank.latitude,
                                                            ),
                                                            longitude: Number(
                                                                bank.longitude,
                                                            ),
                                                            color: "#be123c",
                                                        }),
                                                    )}
                                                    selectedId={String(
                                                        selectedBank.id,
                                                    )}
                                                    onSelect={(id) => {
                                                        const bank = banks.find(
                                                            (item) =>
                                                                String(
                                                                    item.id,
                                                                ) === id,
                                                        );

                                                        if (bank) {
                                                            selectBank(bank);
                                                        }
                                                    }}
                                                    startZoom={12}
                                                    className="h-72 rounded-none"
                                                />
                                            ) : (
                                                <div className="flex h-72 items-center justify-center p-6 text-center text-sm text-muted-foreground">
                                                    {t(
                                                        "Map location is not available for this hospital yet.",
                                                        "এই হাসপাতালের অবস্থান এখনো দেওয়া নেই।",
                                                    )}
                                                </div>
                                            )}
                                            <div className="flex items-center justify-between gap-3 border-t border-sidebar-border/70 p-3">
                                                <span className="text-sm font-medium text-foreground">
                                                    {selectedBank.name}
                                                </span>
                                                {selectedBank.latitude !==
                                                    null &&
                                                    selectedBank.longitude !==
                                                        null && (
                                                        <a
                                                            href={`https://www.openstreetmap.org/?mlat=${selectedBank.latitude}&mlon=${selectedBank.longitude}#map=16/${selectedBank.latitude}/${selectedBank.longitude}`}
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            className="text-sm font-medium text-rose-700 hover:underline"
                                                        >
                                                            {t(
                                                                "Directions",
                                                                "পথ দেখুন",
                                                            )}
                                                        </a>
                                                    )}
                                            </div>
                                        </div>

                                        <div className="rounded-xl border border-sidebar-border/70 bg-card p-4">
                                            <h3 className="font-semibold text-foreground">
                                                {t(
                                                    "Live blood availability",
                                                    "এখন যে রক্ত আছে",
                                                )}
                                            </h3>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {t(
                                                    "Available, unexpired units by blood group and component.",
                                                    "রক্তের গ্রুপ ও উপাদান অনুযায়ী ব্যবহারযোগ্য ব্যাগ।",
                                                )}
                                            </p>
                                            <div className="mt-3 max-h-64 overflow-auto">
                                                <table className="w-full text-left text-xs">
                                                    <thead className="sticky top-0 bg-muted text-muted-foreground">
                                                        <tr>
                                                            <th className="p-2">
                                                                {t(
                                                                    "Group",
                                                                    "গ্রুপ",
                                                                )}
                                                            </th>
                                                            {options.components.map(
                                                                (component) => (
                                                                    <th
                                                                        key={
                                                                            component.value
                                                                        }
                                                                        className="p-2"
                                                                    >
                                                                        {t(
                                                                            component.label,
                                                                            BANGLA_LABELS[
                                                                                component
                                                                                    .label
                                                                            ] ??
                                                                                component.label,
                                                                        )}
                                                                    </th>
                                                                ),
                                                            )}
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        {options.groups.map(
                                                            (group) => (
                                                                <tr
                                                                    key={
                                                                        group.value
                                                                    }
                                                                    className="border-t border-sidebar-border/50"
                                                                >
                                                                    <th className="p-2 font-semibold text-foreground">
                                                                        {
                                                                            group.label
                                                                        }
                                                                    </th>
                                                                    {options.components.map(
                                                                        (
                                                                            component,
                                                                        ) => (
                                                                            <td
                                                                                key={
                                                                                    component.value
                                                                                }
                                                                                className="p-2 text-foreground"
                                                                            >
                                                                                {selectedBank
                                                                                    .availability[
                                                                                    group
                                                                                        .value
                                                                                ]?.[
                                                                                    component
                                                                                        .value
                                                                                ] ??
                                                                                    0}
                                                                            </td>
                                                                        ),
                                                                    )}
                                                                </tr>
                                                            ),
                                                        )}
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                )}
                            </>
                        )}
                    </section>

                    <section className="h-fit rounded-xl border border-sidebar-border/70 bg-card p-5">
                        <div className="flex items-center gap-3">
                            <span className="rounded-lg bg-rose-100 p-2 text-rose-700 dark:bg-rose-950 dark:text-rose-300">
                                <Siren className="size-5" aria-hidden="true" />
                            </span>
                            <div>
                                <h2 className="text-lg font-semibold text-foreground">
                                    {t(
                                        "Emergency donor request",
                                        "জরুরি রক্তের অনুরোধ",
                                    )}
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        "Alert compatible, nearby donors.",
                                        "মিল থাকা কাছের রক্তদাতাদের জানান।",
                                    )}
                                </p>
                            </div>
                        </div>

                        <form
                            onSubmit={submitEmergencyRequest}
                            className="mt-5 flex flex-col gap-4"
                        >
                            <label className="grid gap-1.5 text-sm font-medium text-foreground">
                                {t("Blood bank", "ব্লাড ব্যাংক")}
                                <select
                                    value={data.hospital_id}
                                    onChange={(event) => {
                                        const bankId = Number(
                                            event.target.value,
                                        );
                                        setSelectedBankId(
                                            Number.isNaN(bankId)
                                                ? null
                                                : bankId,
                                        );
                                        setData(
                                            "hospital_id",
                                            event.target.value,
                                        );
                                    }}
                                    required
                                    disabled={banks.length === 0}
                                    className="rounded-md border border-input bg-background px-3 py-2"
                                >
                                    <option value="">
                                        {t(
                                            "Select a blood bank",
                                            "ব্লাড ব্যাংক বেছে নিন",
                                        )}
                                    </option>
                                    {banks.map((bank) => (
                                        <option key={bank.id} value={bank.id}>
                                            {bank.name}
                                        </option>
                                    ))}
                                </select>
                                {errors.hospital_id && (
                                    <span className="text-xs text-destructive">
                                        {errors.hospital_id}
                                    </span>
                                )}
                            </label>

                            <label className="grid gap-1.5 text-sm font-medium text-foreground">
                                {t("Patient blood group", "রোগীর রক্তের গ্রুপ")}
                                <select
                                    value={data.blood_group}
                                    onChange={(event) =>
                                        setData(
                                            "blood_group",
                                            event.target.value,
                                        )
                                    }
                                    required
                                    className="rounded-md border border-input bg-background px-3 py-2"
                                >
                                    {options.groups.map((group) => (
                                        <option
                                            key={group.value}
                                            value={group.value}
                                        >
                                            {group.label}
                                        </option>
                                    ))}
                                </select>
                                {errors.blood_group && (
                                    <span className="text-xs text-destructive">
                                        {errors.blood_group}
                                    </span>
                                )}
                            </label>

                            <label className="grid gap-1.5 text-sm font-medium text-foreground">
                                {t("Blood component", "রক্তের উপাদান")}
                                <select
                                    value={data.component}
                                    onChange={(event) =>
                                        setData("component", event.target.value)
                                    }
                                    required
                                    className="rounded-md border border-input bg-background px-3 py-2"
                                >
                                    {options.components.map((component) => (
                                        <option
                                            key={component.value}
                                            value={component.value}
                                        >
                                            {t(
                                                component.label,
                                                BANGLA_LABELS[
                                                    component.label
                                                ] ?? component.label,
                                            )}
                                        </option>
                                    ))}
                                </select>
                                {errors.component && (
                                    <span className="text-xs text-destructive">
                                        {errors.component}
                                    </span>
                                )}
                            </label>

                            <div className="grid grid-cols-2 gap-3">
                                <label className="grid gap-1.5 text-sm font-medium text-foreground">
                                    {t("Units needed", "কত ব্যাগ লাগবে")}
                                    <input
                                        type="number"
                                        min="1"
                                        max="50"
                                        value={data.units_needed}
                                        onChange={(event) =>
                                            setData(
                                                "units_needed",
                                                event.target.value,
                                            )
                                        }
                                        required
                                        className="rounded-md border border-input bg-background px-3 py-2"
                                    />
                                </label>
                                <label className="grid gap-1.5 text-sm font-medium text-foreground">
                                    {t("Urgency", "কতটা জরুরি")}
                                    <select
                                        value={data.urgency}
                                        onChange={(event) =>
                                            setData(
                                                "urgency",
                                                event.target.value,
                                            )
                                        }
                                        required
                                        className="rounded-md border border-input bg-background px-3 py-2"
                                    >
                                        {options.urgencies.map((urgency) => (
                                            <option
                                                key={urgency.value}
                                                value={urgency.value}
                                            >
                                                {t(
                                                    urgency.label,
                                                    BANGLA_LABELS[
                                                        urgency.label
                                                    ] ?? urgency.label,
                                                )}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            </div>

                            <label className="grid gap-1.5 text-sm font-medium text-foreground">
                                {t("Search donors within", "কত দূরের রক্তদাতা")}{" "}
                                ({number(1)}–{number(defaults.max_radius_km)}{" "}
                                {t("km", "কিমি")})
                                <input
                                    type="number"
                                    min="1"
                                    max={defaults.max_radius_km}
                                    value={data.radius_km}
                                    onChange={(event) =>
                                        setData("radius_km", event.target.value)
                                    }
                                    required
                                    className="rounded-md border border-input bg-background px-3 py-2"
                                />
                            </label>

                            <label className="grid gap-1.5 text-sm font-medium text-foreground">
                                {t(
                                    "Note for donors (optional)",
                                    "রক্তদাতাদের জন্য নোট (ঐচ্ছিক)",
                                )}
                                <textarea
                                    value={data.note}
                                    onChange={(event) =>
                                        setData("note", event.target.value)
                                    }
                                    maxLength={500}
                                    rows={3}
                                    className="rounded-md border border-input bg-background px-3 py-2"
                                />
                            </label>

                            <p className="text-xs text-muted-foreground">
                                {t(
                                    "Only verified, available, compatible donors inside the selected bank’s radius are alerted. Donor phone numbers appear here only after they accept.",
                                    "শুধু যাচাই করা, প্রস্তুত ও মিল থাকা কাছের রক্তদাতাদের জানানো হয়। তাঁরা রাজি হলে তবেই ফোন নম্বর এখানে দেখা যায়।",
                                )}
                            </p>
                            <button
                                type="submit"
                                disabled={processing || banks.length === 0}
                                className="inline-flex items-center justify-center rounded-md bg-rose-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-800 disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                {processing
                                    ? t("Sending request...", "পাঠানো হচ্ছে…")
                                    : t(
                                          "Broadcast emergency request",
                                          "জরুরি অনুরোধ পাঠান",
                                      )}
                            </button>
                        </form>
                    </section>
                </div>

                <section className="rounded-xl border border-sidebar-border/70 bg-card p-5">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <h2 className="text-xl font-semibold text-foreground">
                                {t(
                                    "Donor & recipient hub",
                                    "রক্তদাতা ও গ্রহীতা",
                                )}
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {t(
                                    "Join the verified donor network or manage your alert availability.",
                                    "রক্তদাতা হিসেবে যোগ দিন, অথবা বার্তা পাওয়া চালু বা বন্ধ করুন।",
                                )}
                            </p>
                        </div>
                        {donor && (
                            <span
                                className={`rounded-full px-3 py-1 text-xs font-semibold ${
                                    donor.is_verified
                                        ? "bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200"
                                        : "bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200"
                                }`}
                            >
                                {donor.is_verified
                                    ? t("Verified donor", "যাচাই করা রক্তদাতা")
                                    : t(
                                          "Pending verification",
                                          "যাচাইয়ের অপেক্ষায়",
                                      )}
                            </span>
                        )}
                    </div>

                    {donor ? (
                        <div className="mt-4 flex flex-wrap items-center justify-between gap-4 rounded-lg bg-muted/50 p-4">
                            <div>
                                <p className="font-medium text-foreground">
                                    {donor.name} · {donor.blood_group}
                                    {donor.city ? ` · ${donor.city}` : ""}
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {donor.is_verified
                                        ? t(
                                              "Verified donors can receive emergency alerts when available.",
                                              "যাচাই করা রক্তদাতারা প্রস্তুত থাকলে জরুরি বার্তা পান।",
                                          )
                                        : t(
                                              "Staff must verify your profile before you can receive alerts.",
                                              "বার্তা পাওয়ার আগে কর্মীরা আপনার তথ্য যাচাই করবেন।",
                                          )}
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() =>
                                    router.patch(
                                        route(
                                            "patient.blood-bank.donor-profile.availability",
                                        ),
                                        { is_available: !donor.is_available },
                                        { preserveScroll: true },
                                    )
                                }
                                className={`rounded-md px-4 py-2 text-sm font-semibold ${
                                    donor.is_available
                                        ? "bg-slate-200 text-slate-800 hover:bg-slate-300 dark:bg-slate-700 dark:text-slate-100"
                                        : "bg-emerald-700 text-white hover:bg-emerald-800"
                                }`}
                            >
                                {donor.is_available
                                    ? t(
                                          "Pause donor alerts",
                                          "বার্তা বন্ধ রাখুন",
                                      )
                                    : t(
                                          "Resume donor alerts",
                                          "বার্তা আবার চালু করুন",
                                      )}
                            </button>
                        </div>
                    ) : (
                        <form
                            onSubmit={submitDonorProfile}
                            className="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
                        >
                            <label className="grid gap-1.5 text-sm font-medium text-foreground">
                                {t("Name", "নাম")}
                                <input
                                    value={donorForm.data.name}
                                    onChange={(event) =>
                                        donorForm.setData(
                                            "name",
                                            event.target.value,
                                        )
                                    }
                                    maxLength={255}
                                    required
                                    className="rounded-md border border-input bg-background px-3 py-2"
                                />
                                {donorForm.errors.name && (
                                    <span className="text-xs text-destructive">
                                        {donorForm.errors.name}
                                    </span>
                                )}
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium text-foreground">
                                {t("Phone", "ফোন")}
                                <input
                                    type="tel"
                                    value={donorForm.data.phone}
                                    onChange={(event) =>
                                        donorForm.setData(
                                            "phone",
                                            event.target.value,
                                        )
                                    }
                                    maxLength={40}
                                    required
                                    className="rounded-md border border-input bg-background px-3 py-2"
                                />
                                {donorForm.errors.phone && (
                                    <span className="text-xs text-destructive">
                                        {donorForm.errors.phone}
                                    </span>
                                )}
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium text-foreground">
                                {t("Blood group", "রক্তের গ্রুপ")}
                                <select
                                    value={donorForm.data.blood_group}
                                    onChange={(event) =>
                                        donorForm.setData(
                                            "blood_group",
                                            event.target.value,
                                        )
                                    }
                                    required
                                    className="rounded-md border border-input bg-background px-3 py-2"
                                >
                                    {options.groups.map((group) => (
                                        <option
                                            key={group.value}
                                            value={group.value}
                                        >
                                            {group.label}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium text-foreground">
                                {t("City", "শহর")}
                                <input
                                    value={donorForm.data.city}
                                    onChange={(event) =>
                                        donorForm.setData(
                                            "city",
                                            event.target.value,
                                        )
                                    }
                                    maxLength={120}
                                    className="rounded-md border border-input bg-background px-3 py-2"
                                />
                            </label>

                            <div className="sm:col-span-2 lg:col-span-4">
                                <button
                                    type="button"
                                    onClick={useCurrentLocation}
                                    className="py-2 text-sm font-semibold text-rose-700 hover:underline"
                                >
                                    {t(
                                        "Use my current location",
                                        "আমার বর্তমান অবস্থান দিন",
                                    )}
                                </button>
                                {locationError && (
                                    <p
                                        role="alert"
                                        className="mt-1 text-xs text-destructive"
                                    >
                                        {locationError}
                                    </p>
                                )}
                            </div>
                            <label className="grid gap-1.5 text-sm font-medium text-foreground">
                                {t("Latitude", "অক্ষাংশ")}
                                <input
                                    type="number"
                                    step="any"
                                    min="-90"
                                    max="90"
                                    value={donorForm.data.latitude}
                                    onChange={(event) =>
                                        donorForm.setData(
                                            "latitude",
                                            event.target.value,
                                        )
                                    }
                                    required
                                    className="rounded-md border border-input bg-background px-3 py-2"
                                />
                                {donorForm.errors.latitude && (
                                    <span className="text-xs text-destructive">
                                        {donorForm.errors.latitude}
                                    </span>
                                )}
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium text-foreground">
                                {t("Longitude", "দ্রাঘিমাংশ")}
                                <input
                                    type="number"
                                    step="any"
                                    min="-180"
                                    max="180"
                                    value={donorForm.data.longitude}
                                    onChange={(event) =>
                                        donorForm.setData(
                                            "longitude",
                                            event.target.value,
                                        )
                                    }
                                    required
                                    className="rounded-md border border-input bg-background px-3 py-2"
                                />
                                {donorForm.errors.longitude && (
                                    <span className="text-xs text-destructive">
                                        {donorForm.errors.longitude}
                                    </span>
                                )}
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium text-foreground">
                                {t("Last donated", "শেষ রক্তদান")}
                                <input
                                    type="date"
                                    value={donorForm.data.last_donated_at}
                                    onChange={(event) =>
                                        donorForm.setData(
                                            "last_donated_at",
                                            event.target.value,
                                        )
                                    }
                                    className="rounded-md border border-input bg-background px-3 py-2"
                                />
                            </label>
                            <div className="flex flex-col justify-end gap-3 lg:col-span-4">
                                <label className="flex items-start gap-2 text-sm text-foreground">
                                    <input
                                        type="checkbox"
                                        checked={donorForm.data.consent}
                                        onChange={(event) =>
                                            donorForm.setData(
                                                "consent",
                                                event.target.checked,
                                            )
                                        }
                                        required
                                        className="mt-1"
                                    />
                                    {t(
                                        "I agree to be contacted about compatible emergency blood requests.",
                                        "মিল থাকা জরুরি রক্তের অনুরোধে আমার সঙ্গে যোগাযোগে আমি রাজি।",
                                    )}
                                </label>
                                {donorForm.errors.consent && (
                                    <span className="text-xs text-destructive">
                                        {donorForm.errors.consent}
                                    </span>
                                )}
                                <button
                                    type="submit"
                                    disabled={donorForm.processing}
                                    className="w-fit rounded-md bg-rose-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-rose-800 disabled:opacity-60"
                                >
                                    {donorForm.processing
                                        ? t("Submitting...", "পাঠানো হচ্ছে…")
                                        : t(
                                              "Join donor network",
                                              "রক্তদাতা হিসেবে যোগ দিন",
                                          )}
                                </button>
                            </div>
                        </form>
                    )}
                </section>

                <section className="flex flex-col gap-4">
                    <div>
                        <h2 className="text-xl font-semibold text-foreground">
                            {t("My emergency requests", "আমার জরুরি অনুরোধ")}
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t(
                                "Only donors who accept are shown with a direct call option.",
                                "যাঁরা রাজি হয়েছেন শুধু তাঁদের দেখানো হয়, সরাসরি কল করা যায়।",
                            )}
                        </p>
                    </div>
                    {requests.length === 0 ? (
                        <div className="rounded-xl border border-dashed border-sidebar-border p-6 text-sm text-muted-foreground">
                            {t(
                                "You have not sent an emergency donor request.",
                                "আপনি এখনো কোনো জরুরি অনুরোধ পাঠাননি।",
                            )}
                        </div>
                    ) : (
                        <div className="grid gap-4 lg:grid-cols-2">
                            {requests.map((request) => (
                                <article
                                    key={request.id}
                                    className="rounded-xl border border-sidebar-border/70 bg-card p-5"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <h3 className="font-semibold text-foreground">
                                                {request.blood_group}{" "}
                                                {t(
                                                    request.component,
                                                    BANGLA_LABELS[
                                                        request.component
                                                    ] ?? request.component,
                                                )}
                                            </h3>
                                            <p className="mt-1 text-sm text-muted-foreground">
                                                {request.hospital ??
                                                    t(
                                                        "Hospital",
                                                        "হাসপাতাল",
                                                    )}{" "}
                                                · {number(request.units_needed)}{" "}
                                                {t("bag(s)", "ব্যাগ")}·{" "}
                                                {request.reference}
                                            </p>
                                        </div>
                                        <span className="rounded-full bg-muted px-2.5 py-1 text-xs font-medium capitalize text-foreground">
                                            {t(
                                                request.status,
                                                BANGLA_LABELS[request.status] ??
                                                    request.status,
                                            )}
                                        </span>
                                    </div>

                                    {request.donors.length > 0 ? (
                                        <div className="mt-4 flex flex-col gap-2">
                                            {request.donors.map((donor) => (
                                                <div
                                                    key={donor.id}
                                                    className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-emerald-50 p-3 dark:bg-emerald-950/40"
                                                >
                                                    <div>
                                                        <p className="font-medium text-emerald-950 dark:text-emerald-100">
                                                            {donor.name}{" "}
                                                            <span className="text-sm font-normal">
                                                                (
                                                                {
                                                                    donor.blood_group
                                                                }
                                                                ,{" "}
                                                                {donor.distance_km.toFixed(
                                                                    1,
                                                                )}{" "}
                                                                km)
                                                            </span>
                                                        </p>
                                                        <p className="text-xs text-emerald-800 dark:text-emerald-200">
                                                            {t(
                                                                "Accepted your request",
                                                                "আপনার অনুরোধে রাজি হয়েছেন",
                                                            )}
                                                        </p>
                                                    </div>
                                                    {donor.phone && (
                                                        <a
                                                            href={`tel:${donor.phone}`}
                                                            className="inline-flex items-center gap-2 rounded-md bg-emerald-700 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-800"
                                                        >
                                                            <Phone
                                                                className="size-4"
                                                                aria-hidden="true"
                                                            />
                                                            {t(
                                                                "Call donor",
                                                                "রক্তদাতাকে কল করুন",
                                                            )}
                                                        </a>
                                                    )}
                                                </div>
                                            ))}
                                        </div>
                                    ) : (
                                        <p className="mt-4 text-sm text-muted-foreground">
                                            {request.status === "open"
                                                ? t(
                                                      `Waiting for a response. ${request.donors_notified_count} donor(s) alerted.`,
                                                      `উত্তরের অপেক্ষায়। ${number(request.donors_notified_count)} জন রক্তদাতাকে জানানো হয়েছে।`,
                                                  )
                                                : t(
                                                      "No donors accepted this request.",
                                                      "কেউ এই অনুরোধে রাজি হননি।",
                                                  )}
                                        </p>
                                    )}

                                    {request.status === "open" && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                router.patch(
                                                    route(
                                                        "patient.blood-bank.emergency.cancel",
                                                        request.id,
                                                    ),
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                            className="mt-4 text-sm font-medium text-rose-700 hover:underline"
                                        >
                                            {t(
                                                "Cancel request",
                                                "অনুরোধ বাতিল করুন",
                                            )}
                                        </button>
                                    )}
                                </article>
                            ))}
                        </div>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}

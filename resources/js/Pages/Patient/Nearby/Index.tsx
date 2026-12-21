import StreetMap from "@/Components/patient/street-map";
import {
    Empty,
    Field,
    Loading,
    type Message,
    Notice,
    PageIntro,
    Panel,
    fieldClass,
} from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { patientData, problem } from "@/lib/patient-api";
import { cn } from "@/lib/utils";
import { Head } from "@inertiajs/react";
import { LocateFixed, MapPin, Navigation, Phone, Search } from "lucide-react";
import { type FormEvent, useCallback, useRef, useState } from "react";

type Place = {
    id: string;
    name: string;
    type: string;
    distanceKm: number;
    status: string;
    phone: string | null;
    emergency: string | null;
    address: string | null;
    latitude: number;
    longitude: number;
    colorHex: string;
};

type Position = { latitude: number; longitude: number };

type Kind = "all" | "hospital" | "clinic" | "pharmacy";

const CITIES: [string, string, number, number][] = [
    ["Dhaka", "ঢাকা", 23.8103, 90.4125],
    ["Chattogram", "চট্টগ্রাম", 22.3569, 91.7832],
    ["Khulna", "খুলনা", 22.8456, 89.5403],
    ["Rajshahi", "রাজশাহী", 24.3745, 88.6042],
    ["Sylhet", "সিলেট", 24.8949, 91.8687],
    ["Barishal", "বরিশাল", 22.701, 90.3535],
    ["Rangpur", "রংপুর", 25.7439, 89.2752],
    ["Mymensingh", "ময়মনসিংহ", 24.7471, 90.4203],
];

const DISTANCES = [2, 5, 10, 25, 50];

function kindOf({ type }: Place): Kind {
    if (type === "pharmacy" || type === "clinic") {
        return type;
    }

    return "hospital";
}

function directions({ latitude, longitude }: Position): string {
    return `https://www.google.com/maps/dir/?api=1&destination=${latitude},${longitude}`;
}

export default function Nearby() {
    const text = useText();
    const { t, number } = text;
    const [position, setPosition] = useState<Position | null>(null);
    const [isExact, setIsExact] = useState(false);
    const [places, setPlaces] = useState<Place[] | null>(null);
    const [selected, setSelected] = useState<string | null>(null);
    const [kind, setKind] = useState<Kind>("all");
    const [radius, setRadius] = useState(5);
    const [query, setQuery] = useState("");
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<Message>(null);
    const latest = useRef(0);

    const search = useCallback(
        async (at: Position, within: number, name: string) => {
            const turn = ++latest.current;
            setBusy(true);
            setMessage(null);

            try {
                const { data } = await patientData<{ data: Place[] }>(
                    "nearby",
                    {
                        params: {
                            lat: at.latitude,
                            lng: at.longitude,
                            radius: within,
                            ...(name.trim() ? { query: name.trim() } : {}),
                        },
                    },
                );

                if (turn === latest.current) {
                    setPlaces(data);
                    setSelected(null);
                }
            } catch (error) {
                if (turn === latest.current) {
                    setMessage({
                        kind: "bad",
                        text: problem(
                            error,
                            text,
                            t(
                                "The search did not work. Try again.",
                                "খোঁজা যায়নি। আবার চেষ্টা করুন।",
                            ),
                        ),
                    });
                }
            } finally {
                if (turn === latest.current) {
                    setBusy(false);
                }
            }
        },
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [],
    );

    const goTo = (at: Position, exact: boolean) => {
        setPosition(at);
        setIsExact(exact);
        void search(at, radius, query);
    };

    const locate = () => {
        const failed = () => {
            setBusy(false);
            setMessage({
                kind: "bad",
                text: t(
                    "Your location could not be read. Turn on GPS and allow location for this site, or choose a city.",
                    "আপনার অবস্থান জানা যায়নি। জিপিএস চালু করে অনুমতি দিন, অথবা একটি শহর বেছে নিন।",
                ),
            });
        };

        if (!navigator.geolocation) {
            failed();
            return;
        }

        setBusy(true);
        setMessage(null);
        navigator.geolocation.getCurrentPosition(
            ({ coords }) =>
                goTo(
                    {
                        latitude: coords.latitude,
                        longitude: coords.longitude,
                    },
                    true,
                ),
            failed,
            { enableHighAccuracy: true, timeout: 15_000, maximumAge: 60_000 },
        );
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (position) {
            void search(position, radius, query);
        }
    };

    const kinds: Record<Kind, string> = {
        all: t("All", "সব"),
        hospital: t("Hospitals", "হাসপাতাল"),
        clinic: t("Clinics", "ক্লিনিক"),
        pharmacy: t("Pharmacies", "ফার্মেসি"),
    };
    const shown = (places ?? []).filter(
        (place) => kind === "all" || kindOf(place) === kind,
    );
    const chosen = shown.find(({ id }) => id === selected);
    const title = t("Nearby care", "কাছের হাসপাতাল ও ফার্মেসি");

    return (
        <AppLayout breadcrumbs={[{ title, href: "/patient/nearby" }]}>
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageIntro icon={MapPin} title={title}>
                    {t(
                        "Hospitals, clinics and pharmacies around you, nearest first. Call them or get directions with one tap.",
                        "আপনার আশপাশের হাসপাতাল, ক্লিনিক ও ফার্মেসি, কাছেরটি আগে। এক চাপে কল করুন বা পথ দেখুন।",
                    )}
                </PageIntro>

                <Panel>
                    <form
                        onSubmit={submit}
                        className="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-[auto_1fr_auto_2fr_auto]"
                    >
                        <Button type="button" onClick={locate} disabled={busy}>
                            <LocateFixed
                                className="size-4"
                                aria-hidden="true"
                            />
                            {t("Use my location", "আমার অবস্থান")}
                        </Button>
                        <Field label={t("Or choose a city", "অথবা শহর বাছুন")}>
                            <select
                                className={fieldClass}
                                value=""
                                onChange={(event) => {
                                    const [, , latitude, longitude] =
                                        CITIES[Number(event.target.value)];
                                    goTo({ latitude, longitude }, false);
                                }}
                            >
                                <option value="" disabled>
                                    {t("City", "শহর")}
                                </option>
                                {CITIES.map(([english, bangla], index) => (
                                    <option key={english} value={index}>
                                        {t(english, bangla)}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label={t("Within", "দূরত্ব")}>
                            <select
                                className={fieldClass}
                                value={radius}
                                onChange={(event) => {
                                    const within = Number(event.target.value);
                                    setRadius(within);

                                    if (position) {
                                        void search(position, within, query);
                                    }
                                }}
                            >
                                {DISTANCES.map((distance) => (
                                    <option key={distance} value={distance}>
                                        {number(distance)} {t("km", "কিমি")}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label={t("Name", "নাম")}>
                            <input
                                className={fieldClass}
                                value={query}
                                maxLength={100}
                                onChange={(event) =>
                                    setQuery(event.target.value)
                                }
                            />
                        </Field>
                        <Button
                            type="submit"
                            variant="outline"
                            disabled={!position || busy}
                        >
                            <Search className="size-4" aria-hidden="true" />
                            {t("Search", "খুঁজুন")}
                        </Button>
                    </form>
                </Panel>

                <Notice message={message} />

                {busy && !places && <Loading />}

                {position && places && (
                    <>
                        <div className="flex flex-wrap gap-2">
                            {(Object.keys(kinds) as Kind[]).map((option) => (
                                <Button
                                    key={option}
                                    type="button"
                                    size="sm"
                                    variant={
                                        option === kind ? "default" : "outline"
                                    }
                                    aria-pressed={option === kind}
                                    onClick={() => setKind(option)}
                                >
                                    {kinds[option]}
                                </Button>
                            ))}
                        </div>

                        <div className="grid gap-6 lg:grid-cols-[minmax(0,1.3fr)_minmax(18rem,1fr)]">
                            <StreetMap
                                center={chosen ?? position}
                                you={isExact ? position : undefined}
                                places={shown.map((place) => ({
                                    ...place,
                                    color: place.colorHex,
                                }))}
                                selectedId={selected}
                                onSelect={setSelected}
                                className="h-80 lg:h-[32rem]"
                            />

                            {shown.length === 0 ? (
                                <div className="grid content-start gap-3">
                                    <Empty>
                                        {t(
                                            "No registered place was found here. Try a larger distance, or look on Google Maps.",
                                            "এখানে নিবন্ধিত কিছু পাওয়া যায়নি। দূরত্ব বাড়ান, অথবা গুগল ম্যাপে দেখুন।",
                                        )}
                                    </Empty>
                                    <div className="flex flex-wrap gap-2">
                                        {(
                                            [
                                                ["hospital", kinds.hospital],
                                                ["pharmacy", kinds.pharmacy],
                                            ] as const
                                        ).map(([word, label]) => (
                                            <Button
                                                key={word}
                                                asChild
                                                variant="outline"
                                                size="sm"
                                            >
                                                <a
                                                    href={`https://www.google.com/maps/search/${word}/@${position.latitude},${position.longitude},14z`}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                >
                                                    {label} · Google Maps
                                                </a>
                                            </Button>
                                        ))}
                                    </div>
                                </div>
                            ) : (
                                <ul className="grid content-start gap-3 lg:max-h-[32rem] lg:overflow-y-auto">
                                    {shown.map((place) => (
                                        <li
                                            key={place.id}
                                            className={cn(
                                                "rounded-lg border bg-card p-3",
                                                place.id === selected
                                                    ? "border-primary"
                                                    : "border-sidebar-border/70",
                                            )}
                                        >
                                            <button
                                                type="button"
                                                className="w-full text-left"
                                                aria-pressed={
                                                    place.id === selected
                                                }
                                                onClick={() =>
                                                    setSelected(place.id)
                                                }
                                            >
                                                <span className="flex justify-between gap-3">
                                                    <span className="font-medium text-foreground">
                                                        {place.name}
                                                    </span>
                                                    <span className="shrink-0 text-sm text-muted-foreground">
                                                        {number(
                                                            Math.round(
                                                                place.distanceKm *
                                                                    10,
                                                            ) / 10,
                                                        )}{" "}
                                                        {t("km", "কিমি")}
                                                    </span>
                                                </span>
                                                <span className="mt-0.5 block text-sm text-muted-foreground">
                                                    {[
                                                        place.address,
                                                        place.status !==
                                                            "Hours not available" &&
                                                            place.status,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(" · ")}
                                                </span>
                                            </button>
                                            <div className="mt-3 flex flex-wrap gap-2">
                                                {place.phone && (
                                                    <Button asChild size="sm">
                                                        <a
                                                            href={`tel:${place.phone}`}
                                                        >
                                                            <Phone
                                                                className="size-4"
                                                                aria-hidden="true"
                                                            />
                                                            {t("Call", "কল")}
                                                        </a>
                                                    </Button>
                                                )}
                                                {place.emergency &&
                                                    place.emergency !==
                                                        place.phone && (
                                                        <Button
                                                            asChild
                                                            size="sm"
                                                            variant="destructive"
                                                        >
                                                            <a
                                                                href={`tel:${place.emergency}`}
                                                            >
                                                                <Phone
                                                                    className="size-4"
                                                                    aria-hidden="true"
                                                                />
                                                                {t(
                                                                    "Emergency",
                                                                    "জরুরি",
                                                                )}
                                                            </a>
                                                        </Button>
                                                    )}
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <a
                                                        href={directions(place)}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                    >
                                                        <Navigation
                                                            className="size-4"
                                                            aria-hidden="true"
                                                        />
                                                        {t(
                                                            "Directions",
                                                            "পথ দেখুন",
                                                        )}
                                                    </a>
                                                </Button>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    </>
                )}
            </div>
        </AppLayout>
    );
}

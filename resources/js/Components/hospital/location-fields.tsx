import InputError from "@/Components/input-error";
import StreetMap from "@/Components/patient/street-map";
import { Field, fieldClass } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { findPlace } from "@/lib/location";
import { ExternalLink, LocateFixed } from "lucide-react";
import { useState } from "react";

const inRange = (value: string, limit: number) =>
    value.trim() !== "" &&
    Number.isFinite(Number(value)) &&
    Math.abs(Number(value)) <= limit;

/** Where the map opens before a place is chosen. */
const DHAKA = { latitude: 23.8103, longitude: 90.4125 };

/** The hospital's place on the map, found by the device or typed in. */
export default function LocationFields({
    latitude,
    longitude,
    errors,
    onChange,
}: {
    latitude: string | number;
    longitude: string | number;
    errors: { latitude?: string; longitude?: string };
    onChange: (latitude: string, longitude: string) => void;
}) {
    const { t } = useText();
    const [finding, setFinding] = useState(false);
    const [problem, setProblem] = useState("");
    const lat = String(latitude ?? "");
    const lng = String(longitude ?? "");
    const isPlace = inRange(lat, 90) && inRange(lng, 180);

    const locate = async () => {
        setFinding(true);
        setProblem("");
        try {
            const place = await findPlace();
            onChange(place.latitude.toFixed(6), place.longitude.toFixed(6));
        } catch {
            setProblem(
                t(
                    "Your location was not found. Allow location access, or type the numbers below.",
                    "আপনার অবস্থান পাওয়া যায়নি। লোকেশনের অনুমতি দিন, অথবা নিচে সংখ্যাগুলো লিখুন।",
                ),
            );
        } finally {
            setFinding(false);
        }
    };

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center gap-3">
                <Button
                    type="button"
                    variant="outline"
                    onClick={locate}
                    disabled={finding}
                >
                    <LocateFixed />
                    {finding
                        ? t("Finding…", "খোঁজা হচ্ছে…")
                        : t(
                              "Use my current location",
                              "আমার বর্তমান অবস্থান নিন",
                          )}
                </Button>
                {isPlace && (
                    <a
                        className="inline-flex items-center gap-1 text-sm font-medium text-primary underline"
                        href={`https://www.openstreetmap.org/?mlat=${Number(lat)}&mlon=${Number(lng)}#map=17/${Number(lat)}/${Number(lng)}`}
                        target="_blank"
                        rel="noreferrer"
                    >
                        <ExternalLink className="size-4" aria-hidden="true" />
                        {t("Check it on the map", "মানচিত্রে দেখে নিন")}
                    </a>
                )}
            </div>
            <p className="text-xs text-muted-foreground">
                {t(
                    "Do this while you are at the hospital. Patients find you, and doctors check in, by this place.",
                    "হাসপাতালে থাকা অবস্থায় এটি করুন। এই অবস্থান দিয়েই রোগীরা আপনাকে খুঁজে পান এবং ডাক্তাররা হাজিরা দেন।",
                )}
            </p>
            <InputError message={problem} />
            <div className="space-y-2">
                <StreetMap
                    className="h-72 w-full border"
                    startZoom={isPlace ? 16 : 11}
                    center={
                        isPlace
                            ? { latitude: Number(lat), longitude: Number(lng) }
                            : DHAKA
                    }
                    places={
                        isPlace
                            ? [
                                  {
                                      id: "here",
                                      name: t(
                                          "Your hospital",
                                          "আপনার হাসপাতাল",
                                      ),
                                      latitude: Number(lat),
                                      longitude: Number(lng),
                                      color: "#dc2626",
                                  },
                              ]
                            : []
                    }
                    selectedId="here"
                    onSelect={() => undefined}
                    onPick={(point) =>
                        onChange(
                            point.latitude.toFixed(6),
                            point.longitude.toFixed(6),
                        )
                    }
                />
                <p className="text-xs text-muted-foreground">
                    {t(
                        "Drag the map to your hospital, then press its place to put the pin there.",
                        "মানচিত্র টেনে আপনার হাসপাতালে যান, তারপর সেখানে চাপ দিয়ে পিন বসান।",
                    )}
                </p>
            </div>
            <div className="grid gap-5 md:grid-cols-2">
                <Field label={`${t("Latitude", "অক্ষাংশ")} *`}>
                    <input
                        className={fieldClass}
                        name="latitude"
                        inputMode="decimal"
                        placeholder="23.810300"
                        value={lat}
                        onChange={(event) => onChange(event.target.value, lng)}
                        aria-invalid={!!errors.latitude}
                    />
                    <InputError message={errors.latitude} />
                </Field>
                <Field label={`${t("Longitude", "দ্রাঘিমাংশ")} *`}>
                    <input
                        className={fieldClass}
                        name="longitude"
                        inputMode="decimal"
                        placeholder="90.412500"
                        value={lng}
                        onChange={(event) => onChange(lat, event.target.value)}
                        aria-invalid={!!errors.longitude}
                    />
                    <InputError message={errors.longitude} />
                </Field>
            </div>
        </div>
    );
}

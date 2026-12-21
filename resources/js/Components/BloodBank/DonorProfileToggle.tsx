import { useText } from "@/lib/bilingual";
import { router, useForm } from "@inertiajs/react";
import { type FormEvent, useEffect, useState } from "react";

type PatientProfile = {
    name: string;
    phone: string;
    city: string | null;
    blood_group: string | null;
};

type DonorProfile = {
    name: string;
    phone: string;
    blood_group: string;
    latitude: number | string;
    longitude: number | string;
    city: string | null;
    last_donated_at: string | null;
    is_verified: boolean;
    is_available: boolean;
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

type Props = {
    patient: PatientProfile;
    donor: DonorProfile | null;
};

const bloodGroups = ["A+", "A-", "B+", "B-", "AB+", "AB-", "O+", "O-"];

export default function DonorProfileToggle({ patient, donor }: Props) {
    const { t } = useText();
    const [showRegistration, setShowRegistration] = useState(false);
    const [locationError, setLocationError] = useState<string | null>(null);
    const [isAvailable, setIsAvailable] = useState(
        donor?.is_available ?? false,
    );
    const form = useForm<DonorForm>({
        name: donor?.name ?? patient.name,
        phone: donor?.phone ?? patient.phone,
        blood_group: donor?.blood_group ?? patient.blood_group ?? "",
        latitude: donor ? String(donor.latitude) : "",
        longitude: donor ? String(donor.longitude) : "",
        city: donor?.city ?? patient.city ?? "",
        last_donated_at: donor?.last_donated_at ?? "",
        consent: false,
    });

    useEffect(() => {
        setIsAvailable(donor?.is_available ?? false);
    }, [donor?.is_available]);

    const updateAvailability = (isAvailable: boolean) => {
        router.patch(
            route("patient.blood-bank.donor-profile.availability"),
            { is_available: isAvailable },
            {
                preserveScroll: true,
                onError: () => setIsAvailable(!isAvailable),
            },
        );
        setIsAvailable(isAvailable);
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
                form.setData("latitude", String(coords.latitude));
                form.setData("longitude", String(coords.longitude));
                setLocationError(null);
            },
            () =>
                setLocationError(
                    t(
                        "Could not read your location. Allow location access or try again.",
                        "আপনার অবস্থান জানা যায়নি। অনুমতি দিয়ে আবার চেষ্টা করুন।",
                    ),
                ),
        );
    };

    const saveDonorProfile = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (donor) {
            form.patch(route("patient.blood-bank.donor-profile.update"), {
                preserveScroll: true,
            });

            return;
        }

        form.post(route("patient.blood-bank.donor-profile.store"), {
            preserveScroll: true,
        });
    };

    return (
        <section className="w-full rounded-xl border border-sidebar-border/70 bg-card p-5">
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 className="text-xl font-semibold text-foreground">
                        {t("Blood donor profile", "রক্তদাতা প্রোফাইল")}
                    </h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {t(
                            "Opt in to compatible emergency requests using this patient account.",
                            "এই অ্যাকাউন্ট দিয়েই মিল থাকা জরুরি অনুরোধ পেতে রাজি হন।",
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
                            : t("Pending verification", "যাচাইয়ের অপেক্ষায়")}
                    </span>
                )}
            </div>
            <p className="mt-2 text-sm text-muted-foreground">
                {t(
                    "Blood bank staff verify donor details before emergency alerts are sent.",
                    "জরুরি বার্তা পাঠানোর আগে ব্লাড ব্যাংকের কর্মীরা তথ্য যাচাই করেন।",
                )}
            </p>

            <label className="mt-4 flex items-center gap-3 text-sm font-medium text-foreground">
                <input
                    type="checkbox"
                    checked={donor ? isAvailable : showRegistration}
                    onChange={(event) => {
                        if (donor) {
                            updateAvailability(event.target.checked);
                            return;
                        }

                        setShowRegistration(event.target.checked);
                    }}
                    aria-label={t(
                        "Blood donor availability",
                        "রক্ত দিতে প্রস্তুত",
                    )}
                    className="size-4 accent-rose-700"
                />
                {donor
                    ? donor.is_available
                        ? t(
                              "Available for blood donor alerts",
                              "রক্তের অনুরোধ পেতে প্রস্তুত",
                          )
                        : t(
                              "Blood donor alerts paused",
                              "রক্তের অনুরোধ বন্ধ আছে",
                          )
                    : t("Turn on Blood Donor", "রক্তদাতা হিসেবে চালু করুন")}
            </label>

            {(donor || showRegistration) && (
                <form
                    onSubmit={saveDonorProfile}
                    className="mt-5 grid gap-4 sm:grid-cols-2"
                >
                    <label className="grid gap-1.5 text-sm font-medium text-foreground">
                        {t("Name", "নাম")}
                        <input
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData("name", event.target.value)
                            }
                            maxLength={255}
                            required
                            className="rounded-md border border-input bg-background px-3 py-2"
                        />
                        {form.errors.name && (
                            <span className="text-xs text-destructive">
                                {form.errors.name}
                            </span>
                        )}
                    </label>
                    <label className="grid gap-1.5 text-sm font-medium text-foreground">
                        {t("Phone", "ফোন")}
                        <input
                            type="tel"
                            value={form.data.phone}
                            onChange={(event) =>
                                form.setData("phone", event.target.value)
                            }
                            maxLength={40}
                            required
                            className="rounded-md border border-input bg-background px-3 py-2"
                        />
                        {form.errors.phone && (
                            <span className="text-xs text-destructive">
                                {form.errors.phone}
                            </span>
                        )}
                    </label>
                    <label className="grid gap-1.5 text-sm font-medium text-foreground">
                        {t("Blood group", "রক্তের গ্রুপ")}
                        <select
                            value={form.data.blood_group}
                            onChange={(event) =>
                                form.setData("blood_group", event.target.value)
                            }
                            required
                            className="rounded-md border border-input bg-background px-3 py-2"
                        >
                            <option value="">
                                {t(
                                    "Select blood group",
                                    "রক্তের গ্রুপ বেছে নিন",
                                )}
                            </option>
                            {bloodGroups.map((bloodGroup) => (
                                <option key={bloodGroup} value={bloodGroup}>
                                    {bloodGroup}
                                </option>
                            ))}
                        </select>
                        {form.errors.blood_group && (
                            <span className="text-xs text-destructive">
                                {form.errors.blood_group}
                            </span>
                        )}
                    </label>
                    <label className="grid gap-1.5 text-sm font-medium text-foreground">
                        {t("Last donation date", "শেষ রক্তদানের তারিখ")}
                        <input
                            type="date"
                            value={form.data.last_donated_at}
                            onChange={(event) =>
                                form.setData(
                                    "last_donated_at",
                                    event.target.value,
                                )
                            }
                            max={new Date().toISOString().slice(0, 10)}
                            className="rounded-md border border-input bg-background px-3 py-2"
                        />
                        {form.errors.last_donated_at && (
                            <span className="text-xs text-destructive">
                                {form.errors.last_donated_at}
                            </span>
                        )}
                    </label>
                    <label className="grid gap-1.5 text-sm font-medium text-foreground">
                        {t("City", "শহর")}
                        <input
                            value={form.data.city}
                            onChange={(event) =>
                                form.setData("city", event.target.value)
                            }
                            maxLength={120}
                            className="rounded-md border border-input bg-background px-3 py-2"
                        />
                        {form.errors.city && (
                            <span className="text-xs text-destructive">
                                {form.errors.city}
                            </span>
                        )}
                    </label>

                    <div className="grid gap-2 sm:col-span-2">
                        <p className="text-sm font-medium text-foreground">
                            {t(
                                "Location for nearby matching",
                                "কাছের অনুরোধ মেলাতে আপনার অবস্থান",
                            )}
                        </p>
                        <div className="flex flex-wrap items-center gap-3">
                            <button
                                type="button"
                                onClick={useCurrentLocation}
                                className="rounded-md border border-input px-3 py-2 text-sm font-medium text-foreground hover:bg-muted"
                            >
                                {t(
                                    "Use current location",
                                    "বর্তমান অবস্থান দিন",
                                )}
                            </button>
                            {form.data.latitude && form.data.longitude && (
                                <span className="text-xs text-muted-foreground">
                                    {t(
                                        "Location saved for donor matching.",
                                        "অবস্থান দেওয়া হয়েছে।",
                                    )}
                                </span>
                            )}
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <label className="grid gap-1.5 text-sm font-medium text-foreground">
                                {t("Latitude", "অক্ষাংশ")}
                                <input
                                    type="number"
                                    min="-90"
                                    max="90"
                                    step="any"
                                    value={form.data.latitude}
                                    onChange={(event) =>
                                        form.setData(
                                            "latitude",
                                            event.target.value,
                                        )
                                    }
                                    required
                                    className="rounded-md border border-input bg-background px-3 py-2"
                                />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium text-foreground">
                                {t("Longitude", "দ্রাঘিমাংশ")}
                                <input
                                    type="number"
                                    min="-180"
                                    max="180"
                                    step="any"
                                    value={form.data.longitude}
                                    onChange={(event) =>
                                        form.setData(
                                            "longitude",
                                            event.target.value,
                                        )
                                    }
                                    required
                                    className="rounded-md border border-input bg-background px-3 py-2"
                                />
                            </label>
                        </div>
                        {locationError && (
                            <p
                                role="alert"
                                className="text-xs text-destructive"
                            >
                                {locationError}
                            </p>
                        )}
                        {(form.errors.latitude || form.errors.longitude) && (
                            <p className="text-xs text-destructive">
                                {t(
                                    "Use current location or enter valid coordinates for nearby donor matching.",
                                    "বর্তমান অবস্থান দিন, অথবা সঠিক স্থানাঙ্ক লিখুন।",
                                )}
                            </p>
                        )}
                    </div>

                    {!donor && (
                        <label className="flex items-start gap-2 text-sm text-foreground sm:col-span-2">
                            <input
                                type="checkbox"
                                checked={form.data.consent}
                                onChange={(event) =>
                                    form.setData(
                                        "consent",
                                        event.target.checked,
                                    )
                                }
                                required
                                className="mt-1"
                            />
                            {t(
                                "I agree to share my location and be contacted about compatible emergency blood requests.",
                                "আমার অবস্থান জানাতে এবং মিল থাকা জরুরি রক্তের অনুরোধে যোগাযোগে আমি রাজি।",
                            )}
                            {form.errors.consent && (
                                <span className="text-xs text-destructive">
                                    {form.errors.consent}
                                </span>
                            )}
                        </label>
                    )}

                    <button
                        type="submit"
                        disabled={form.processing}
                        className="w-fit rounded-md bg-rose-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-rose-800 disabled:cursor-not-allowed disabled:opacity-60 sm:col-span-2"
                    >
                        {form.processing
                            ? t("Saving...", "সেভ হচ্ছে…")
                            : donor
                              ? t(
                                    "Save donor details",
                                    "রক্তদাতার তথ্য সেভ করুন",
                                )
                              : t(
                                    "Join donor network",
                                    "রক্তদাতা হিসেবে যোগ দিন",
                                )}
                    </button>
                </form>
            )}
        </section>
    );
}

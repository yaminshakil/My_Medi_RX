import FlashBanner from "@/Components/hospital/FlashBanner";
import InputError from "@/Components/input-error";
import {
    ConfirmButton,
    Empty,
    Field,
    PageIntro,
    Panel,
    fieldClass,
} from "@/Components/patient/ui";
import {
    LICENCE_TYPES,
    useLicenceType,
    StatusTag,
} from "@/Components/pharmacy/labels";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { today, useText } from "@/lib/bilingual";
import { findPlace } from "@/lib/location";
import { Head, router, useForm } from "@inertiajs/react";
import { Check, FileText, MapPin, Store } from "lucide-react";
import { type FormEvent, type ReactNode, useState } from "react";

const ADDRESS_FIELDS = [
    "address_line_1",
    "address_line_2",
    "division",
    "district",
    "upazila",
    "union",
    "postal_code",
    "latitude",
    "longitude",
] as const;

type Address = Record<(typeof ADDRESS_FIELDS)[number], string | null>;

type Pharmacy = {
    name: string;
    phone: string | null;
    email: string | null;
    description: string | null;
    status: string;
    rejection_reason: string | null;
    expiry_alert_days: number;
    logo: string | null;
    address: Address | null;
};

type License = {
    id: number;
    license_number: string;
    license_type: string | null;
    status: string;
    rejection_reason: string | null;
    issued_date: string | null;
    expiry_date: string | null;
    expired: boolean;
};

type Pharmacist = {
    id: number;
    name: string;
    registration_number: string | null;
    phone: string | null;
    email: string | null;
    qualification: string | null;
    is_primary: boolean;
    status: string;
    rejection_reason: string | null;
};

function DetailsForm({ pharmacy }: { pharmacy: Pharmacy | null }) {
    const { t } = useText();
    const [locating, setLocating] = useState(false);
    const [placeProblem, setPlaceProblem] = useState("");
    const { data, setData, post, processing, errors } = useForm({
        name: pharmacy?.name ?? "",
        phone: pharmacy?.phone ?? "",
        email: pharmacy?.email ?? "",
        description: pharmacy?.description ?? "",
        expiry_alert_days: String(pharmacy?.expiry_alert_days ?? 30),
        logo: null as File | null,
        address: Object.fromEntries(
            ADDRESS_FIELDS.map((field) => [
                field,
                String(pharmacy?.address?.[field] ?? ""),
            ]),
        ) as Record<(typeof ADDRESS_FIELDS)[number], string>,
    });
    const problems = errors as Record<string, string | undefined>;
    const setAddress = (values: Partial<typeof data.address>) =>
        setData("address", { ...data.address, ...values });

    const locate = async () => {
        setLocating(true);
        setPlaceProblem("");

        try {
            const place = await findPlace();
            setAddress({
                latitude: place.latitude.toFixed(7),
                longitude: place.longitude.toFixed(7),
            });
        } catch {
            setPlaceProblem(
                t(
                    "Your location was not found. Allow location access, or type the numbers from a map.",
                    "অবস্থান পাওয়া যায়নি। লোকেশনের অনুমতি দিন, অথবা ম্যাপ থেকে সংখ্যা লিখুন।",
                ),
            );
        }

        setLocating(false);
    };

    const save = (event: FormEvent) => {
        event.preventDefault();
        post(route("pharmacy.profile.save"), {
            preserveScroll: true,
            forceFormData: true,
        });
    };

    const addressField = (
        field: (typeof ADDRESS_FIELDS)[number],
        label: string,
        required = false,
    ) => (
        <Field label={label}>
            <input
                className={fieldClass}
                required={required}
                value={data.address[field]}
                onChange={(event) =>
                    setAddress({ [field]: event.target.value })
                }
            />
            <InputError message={problems[`address.${field}`]} />
        </Field>
    );
    const { latitude, longitude } = data.address;

    return (
        <form onSubmit={save} className="grid gap-4 sm:grid-cols-2">
            <Field
                label={t("Pharmacy name", "ফার্মেসির নাম")}
                hint={
                    pharmacy?.status === "approved"
                        ? t(
                              "Checked against your licence. Contact support to change it.",
                              "লাইসেন্সের সঙ্গে মিলিয়ে অনুমোদিত। বদলাতে সাপোর্টে যোগাযোগ করুন।",
                          )
                        : t(
                              "As written on the drug licence.",
                              "ড্রাগ লাইসেন্সে যেমন লেখা আছে।",
                          )
                }
            >
                <input
                    className={fieldClass}
                    required
                    readOnly={pharmacy?.status === "approved"}
                    value={data.name}
                    onChange={(event) => setData("name", event.target.value)}
                />
                <InputError message={errors.name} />
            </Field>
            <Field label={t("Phone", "ফোন")}>
                <input
                    type="tel"
                    className={fieldClass}
                    required
                    value={data.phone}
                    onChange={(event) => setData("phone", event.target.value)}
                    placeholder="01712345678"
                />
                <InputError message={errors.phone} />
            </Field>
            <Field label={t("Email (optional)", "ইমেইল (ঐচ্ছিক)")}>
                <input
                    type="email"
                    className={fieldClass}
                    value={data.email}
                    onChange={(event) => setData("email", event.target.value)}
                />
                <InputError message={errors.email} />
            </Field>
            <Field label={t("Logo (optional)", "লোগো (ঐচ্ছিক)")}>
                <input
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    className={fieldClass}
                    onChange={(event) =>
                        setData("logo", event.target.files?.[0] ?? null)
                    }
                />
                {pharmacy?.logo && !data.logo && (
                    <img
                        src={pharmacy.logo}
                        alt=""
                        className="size-14 rounded-md border object-cover"
                    />
                )}
                <InputError message={errors.logo} />
            </Field>
            {addressField(
                "address_line_1",
                t("House, road and area", "বাড়ি, রাস্তা ও এলাকা"),
                true,
            )}
            {addressField(
                "address_line_2",
                t("Landmark (optional)", "কাছের পরিচিত স্থান (ঐচ্ছিক)"),
            )}
            {addressField("district", t("District", "জেলা"), true)}
            {addressField("upazila", t("Upazila or thana", "উপজেলা বা থানা"))}
            {addressField("division", t("Division", "বিভাগ"))}
            {addressField("union", t("Union or ward", "ইউনিয়ন বা ওয়ার্ড"))}
            {addressField("postal_code", t("Postcode", "পোস্টকোড"))}
            <Field
                label={t(
                    "Warn me before expiry (days)",
                    "মেয়াদ শেষের কত দিন আগে জানাব",
                )}
            >
                <input
                    type="number"
                    min={1}
                    max={365}
                    required
                    className={fieldClass}
                    value={data.expiry_alert_days}
                    onChange={(event) =>
                        setData("expiry_alert_days", event.target.value)
                    }
                />
                <InputError message={errors.expiry_alert_days} />
            </Field>
            <div className="grid gap-3 rounded-lg border p-4 sm:col-span-2 sm:grid-cols-2">
                <div className="flex flex-wrap items-center gap-3 sm:col-span-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={locating}
                        onClick={locate}
                    >
                        <MapPin className="size-4" aria-hidden="true" />
                        {locating
                            ? t("Finding…", "খোঁজা হচ্ছে…")
                            : t(
                                  "Use my current location",
                                  "এখনকার অবস্থান ব্যবহার করুন",
                              )}
                    </Button>
                    {latitude && longitude && (
                        <a
                            className="text-sm text-primary hover:underline"
                            target="_blank"
                            rel="noreferrer"
                            href={`https://www.google.com/maps?q=${encodeURIComponent(`${latitude},${longitude}`)}`}
                        >
                            {t("Check on map", "ম্যাপে দেখুন")}
                        </a>
                    )}
                    <span className="text-sm text-muted-foreground">
                        {t(
                            "Press this while you are at the pharmacy.",
                            "ফার্মেসিতে থাকা অবস্থায় চাপুন।",
                        )}
                    </span>
                </div>
                {addressField("latitude", t("Latitude", "অক্ষাংশ"))}
                {addressField("longitude", t("Longitude", "দ্রাঘিমাংশ"))}
                <InputError message={placeProblem} />
            </div>
            <Field
                label={t(
                    "About your pharmacy (optional)",
                    "আপনার ফার্মেসি সম্পর্কে (ঐচ্ছিক)",
                )}
                className="sm:col-span-2"
            >
                <textarea
                    rows={3}
                    className={fieldClass}
                    value={data.description}
                    onChange={(event) =>
                        setData("description", event.target.value)
                    }
                />
                <InputError message={errors.description} />
            </Field>
            <Button
                type="submit"
                disabled={processing}
                className="sm:col-span-2 sm:justify-self-end"
            >
                {pharmacy
                    ? t("Save details", "তথ্য সংরক্ষণ করুন")
                    : t("Register pharmacy", "ফার্মেসি নিবন্ধন করুন")}
            </Button>
        </form>
    );
}

function LicenseForm() {
    const { t } = useText();
    const { data, setData, post, processing, errors, reset } = useForm({
        license_number: "",
        license_type: "",
        issued_date: "",
        expiry_date: "",
        document: null as File | null,
    });

    const save = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const form = event.currentTarget;
        post(route("pharmacy.licenses.store"), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                reset();
                form.reset();
            },
        });
    };

    return (
        <form
            onSubmit={save}
            className="grid gap-4 border-t pt-4 sm:grid-cols-2"
        >
            <Field label={t("Licence number", "লাইসেন্স নম্বর")}>
                <input
                    required
                    className={fieldClass}
                    value={data.license_number}
                    onChange={(event) =>
                        setData("license_number", event.target.value)
                    }
                />
                <InputError message={errors.license_number} />
            </Field>
            <Field label={t("Licence type", "লাইসেন্সের ধরন")}>
                <select
                    required
                    className={fieldClass}
                    value={data.license_type}
                    onChange={(event) =>
                        setData("license_type", event.target.value)
                    }
                >
                    <option value="">{t("Choose…", "বেছে নিন…")}</option>
                    {LICENCE_TYPES.map(([value, english, bangla]) => (
                        <option key={value} value={value}>
                            {t(english, bangla)}
                        </option>
                    ))}
                </select>
                <InputError message={errors.license_type} />
            </Field>
            <Field label={t("Issued on", "ইস্যুর তারিখ")}>
                <input
                    type="date"
                    max={today()}
                    className={fieldClass}
                    value={data.issued_date}
                    onChange={(event) =>
                        setData("issued_date", event.target.value)
                    }
                />
                <InputError message={errors.issued_date} />
            </Field>
            <Field label={t("Valid until", "মেয়াদ")}>
                <input
                    type="date"
                    className={fieldClass}
                    value={data.expiry_date}
                    onChange={(event) =>
                        setData("expiry_date", event.target.value)
                    }
                />
                <InputError message={errors.expiry_date} />
            </Field>
            <Field
                label={t("Scan or photo", "স্ক্যান বা ছবি")}
                hint={t("PDF, JPG or PNG.", "PDF, JPG বা PNG।")}
            >
                <input
                    type="file"
                    required
                    accept=".pdf,.jpg,.jpeg,.png"
                    className={fieldClass}
                    onChange={(event) =>
                        setData("document", event.target.files?.[0] ?? null)
                    }
                />
                <InputError message={errors.document} />
            </Field>
            <Button
                type="submit"
                disabled={processing}
                className="self-start sm:mt-6 sm:justify-self-end"
            >
                {t("Upload licence", "লাইসেন্স আপলোড করুন")}
            </Button>
        </form>
    );
}

function PharmacistForm() {
    const { t } = useText();
    const { data, setData, post, processing, errors, reset } = useForm({
        name: "",
        registration_number: "",
        qualification: "",
        phone: "",
        email: "",
        registration_document: null as File | null,
    });
    const fields = [
        ["name", t("Full name", "পুরো নাম")],
        ["registration_number", t("Registration number", "রেজিস্ট্রেশন নম্বর")],
        ["qualification", t("Qualification", "যোগ্যতা")],
        ["phone", t("Phone", "ফোন")],
        ["email", t("Email", "ইমেইল")],
    ] as const;

    const save = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const form = event.currentTarget;
        post(route("pharmacy.pharmacists.store"), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                reset();
                form.reset();
            },
        });
    };

    return (
        <form
            onSubmit={save}
            className="grid gap-4 border-t pt-4 sm:grid-cols-2"
        >
            {fields.map(([name, label]) => (
                <Field key={name} label={label}>
                    <input
                        required={
                            name === "name" || name === "registration_number"
                        }
                        type={name === "email" ? "email" : "text"}
                        className={fieldClass}
                        value={data[name]}
                        onChange={(event) => setData(name, event.target.value)}
                    />
                    <InputError message={errors[name]} />
                </Field>
            ))}
            <Field
                label={t(
                    "Registration certificate",
                    "রেজিস্ট্রেশন সার্টিফিকেট",
                )}
                hint={t(
                    "PDF, JPG or PNG, up to 10 MB.",
                    "PDF, JPG বা PNG, সর্বোচ্চ ১০ MB।",
                )}
            >
                <input
                    type="file"
                    required
                    accept=".pdf,.jpg,.jpeg,.png"
                    className={fieldClass}
                    onChange={(event) =>
                        setData(
                            "registration_document",
                            event.target.files?.[0] ?? null,
                        )
                    }
                />
                <InputError message={errors.registration_document} />
            </Field>
            <Button
                type="submit"
                disabled={processing}
                className="sm:col-span-2 sm:justify-self-end"
            >
                {t("Add pharmacist", "ফার্মাসিস্ট যোগ করুন")}
            </Button>
        </form>
    );
}

function Credential({
    title,
    details,
    status,
    reason,
    documentUrl,
    onDelete,
}: {
    title: ReactNode;
    details: string;
    status: string;
    reason: string | null;
    documentUrl: string;
    onDelete: (() => void) | null;
}) {
    const { t } = useText();

    return (
        <li className="flex flex-wrap items-start justify-between gap-3 py-3">
            <div className="min-w-0">
                <p className="font-medium break-words">{title}</p>
                <p className="text-sm break-words text-muted-foreground">
                    {details}
                </p>
                {reason && (
                    <p className="text-sm text-red-700 dark:text-red-300">
                        {reason}
                    </p>
                )}
            </div>
            <div className="flex flex-wrap items-center gap-2">
                <StatusTag status={status} />
                <Button asChild size="sm" variant="outline">
                    <a href={documentUrl}>
                        <FileText className="size-4" aria-hidden="true" />
                        {t("Document", "কাগজ")}
                    </a>
                </Button>
                {onDelete && (
                    <ConfirmButton
                        question={t("Delete for good?", "স্থায়ীভাবে মুছবেন?")}
                        onConfirm={onDelete}
                    >
                        {t("Delete", "মুছুন")}
                    </ConfirmButton>
                )}
            </div>
        </li>
    );
}

export default function Profile({
    pharmacy,
    licenses,
    pharmacists,
}: {
    pharmacy: Pharmacy | null;
    licenses: License[];
    pharmacists: Pharmacist[];
}) {
    const { t, date } = useText();
    const licenceType = useLicenceType();
    const title = t("Pharmacy profile", "ফার্মেসির প্রোফাইল");
    const steps: [string, boolean][] = [
        [t("Pharmacy details", "ফার্মেসির তথ্য"), pharmacy !== null],
        [t("Drug licence", "ড্রাগ লাইসেন্স"), licenses.length > 0],
        [t("Pharmacist", "ফার্মাসিস্ট"), pharmacists.length > 0],
        [
            t("Administrator’s approval", "অ্যাডমিনের অনুমোদন"),
            pharmacy?.status === "approved",
        ],
    ];
    const canUpload = pharmacy !== null && pharmacy.status !== "suspended";

    return (
        <AppLayout breadcrumbs={[{ title, href: route("pharmacy.profile") }]}>
            <Head title={title} />
            <div className="grid gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <PageIntro icon={Store} title={title}>
                        {t(
                            "Your details, licences and pharmacists. Patients can choose you after approval.",
                            "আপনার তথ্য, লাইসেন্স ও ফার্মাসিস্ট। অনুমোদনের পরে রোগীরা আপনাকে বেছে নিতে পারবেন।",
                        )}
                    </PageIntro>
                    {pharmacy && <StatusTag status={pharmacy.status} />}
                </div>
                <FlashBanner errorKeys={["credential"]} />
                {pharmacy?.status !== "approved" && (
                    <Panel
                        title={t("Steps to approval", "অনুমোদনের ধাপ")}
                        hint={pharmacy?.rejection_reason}
                    >
                        <ol className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            {steps.map(([label, done], index) => (
                                <li
                                    key={label}
                                    className="flex items-center gap-2 text-sm"
                                >
                                    <span
                                        className={`flex size-6 items-center justify-center rounded-full text-xs font-semibold ${done ? "bg-emerald-700 text-white" : "bg-muted text-foreground"}`}
                                    >
                                        {done ? (
                                            <Check
                                                className="size-4"
                                                aria-label={t("Done", "হয়েছে")}
                                            />
                                        ) : (
                                            index + 1
                                        )}
                                    </span>
                                    {label}
                                </li>
                            ))}
                        </ol>
                    </Panel>
                )}
                <Panel title={t("Pharmacy details", "ফার্মেসির তথ্য")}>
                    <DetailsForm pharmacy={pharmacy} />
                </Panel>
                {pharmacy && (
                    <>
                        <Panel title={t("Licences", "লাইসেন্স")}>
                            {licenses.length === 0 ? (
                                <div className="mb-4">
                                    <Empty>
                                        {t(
                                            "Upload your drug licence to be approved.",
                                            "অনুমোদন পেতে ড্রাগ লাইসেন্স আপলোড করুন।",
                                        )}
                                    </Empty>
                                </div>
                            ) : (
                                <ul className="mb-4 divide-y">
                                    {licenses.map((license) => (
                                        <Credential
                                            key={license.id}
                                            title={license.license_number}
                                            details={[
                                                licenceType(
                                                    license.license_type,
                                                ),
                                                license.expiry_date &&
                                                    `${t("Valid until", "মেয়াদ")} ${date(license.expiry_date)}`,
                                            ]
                                                .filter(Boolean)
                                                .join(" · ")}
                                            status={
                                                license.expired
                                                    ? "expired"
                                                    : license.status
                                            }
                                            reason={license.rejection_reason}
                                            documentUrl={route(
                                                "pharmacy.licenses.document",
                                                license.id,
                                            )}
                                            onDelete={
                                                canUpload &&
                                                license.status !== "verified"
                                                    ? () =>
                                                          router.delete(
                                                              route(
                                                                  "pharmacy.licenses.destroy",
                                                                  license.id,
                                                              ),
                                                              {
                                                                  preserveScroll: true,
                                                              },
                                                          )
                                                    : null
                                            }
                                        />
                                    ))}
                                </ul>
                            )}
                            {canUpload && <LicenseForm />}
                        </Panel>
                        <Panel title={t("Pharmacists", "ফার্মাসিস্ট")}>
                            {pharmacists.length === 0 ? (
                                <div className="mb-4">
                                    <Empty>
                                        {t(
                                            "Add the registered pharmacist who works here.",
                                            "এখানে কর্মরত নিবন্ধিত ফার্মাসিস্টকে যোগ করুন।",
                                        )}
                                    </Empty>
                                </div>
                            ) : (
                                <ul className="mb-4 divide-y">
                                    {pharmacists.map((pharmacist) => (
                                        <Credential
                                            key={pharmacist.id}
                                            title={
                                                <>
                                                    {pharmacist.name}
                                                    {pharmacist.is_primary && (
                                                        <span className="ml-2 text-sm font-normal text-muted-foreground">
                                                            {t(
                                                                "Main pharmacist",
                                                                "প্রধান ফার্মাসিস্ট",
                                                            )}
                                                        </span>
                                                    )}
                                                </>
                                            }
                                            details={[
                                                pharmacist.registration_number,
                                                pharmacist.qualification,
                                                pharmacist.phone,
                                                pharmacist.email,
                                            ]
                                                .filter(Boolean)
                                                .join(" · ")}
                                            status={pharmacist.status}
                                            reason={pharmacist.rejection_reason}
                                            documentUrl={route(
                                                "pharmacy.pharmacists.document",
                                                pharmacist.id,
                                            )}
                                            onDelete={
                                                canUpload
                                                    ? () =>
                                                          router.delete(
                                                              route(
                                                                  "pharmacy.pharmacists.destroy",
                                                                  pharmacist.id,
                                                              ),
                                                              {
                                                                  preserveScroll: true,
                                                              },
                                                          )
                                                    : null
                                            }
                                        />
                                    ))}
                                </ul>
                            )}
                            {canUpload && <PharmacistForm />}
                        </Panel>
                    </>
                )}
            </div>
        </AppLayout>
    );
}

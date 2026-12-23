import Panel from "@/Components/dashboard/Panel";
import FlashBanner from "@/Components/hospital/FlashBanner";
import HospitalPageHeader, {
    type HospitalOption,
} from "@/Components/hospital/page-header";
import InputError from "@/Components/input-error";
import { ConfirmButton, Field, fieldClass } from "@/Components/patient/ui";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { Head, router, useForm } from "@inertiajs/react";
import { Mail, Trash2, UserPlus } from "lucide-react";
import { type FormEvent } from "react";

type Job = "Receptionist" | "Nurse";

type Member = {
    id: number;
    name: string;
    email: string;
    mobile: string | null;
    job: Job | null;
    invited: boolean;
};

export default function HospitalStaffIndex({
    hospital,
    hospitals,
    staff,
}: {
    hospital: HospitalOption | null;
    hospitals: HospitalOption[];
    staff: Member[];
}) {
    const { t } = useText();
    const query: Record<string, number> =
        hospitals.length > 0 && hospital ? { hospital_id: hospital.id } : {};
    const form = useForm({
        name: "",
        email: "",
        mobile: "",
        job: "Receptionist" as Job,
    });
    const title = t("Receptionists and nurses", "রিসেপশনিস্ট ও নার্স");
    const jobs: [Job, string][] = [
        ["Receptionist", t("Receptionist", "রিসেপশনিস্ট")],
        ["Nurse", t("Nurse", "নার্স")],
    ];

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, ...query }));
        form.post(route("hospital.staff.store"), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <AppLayout>
            <Head title={title} />
            <section className="mx-auto w-full max-w-[1400px] space-y-5 p-4 sm:p-6">
                <HospitalPageHeader
                    title={title}
                    hospital={hospital}
                    hospitals={hospitals}
                    url={route("hospital.staff.index")}
                />
                <FlashBanner />

                {hospital && (
                    <div className="grid gap-5 xl:grid-cols-[380px_minmax(0,1fr)]">
                        <Panel title={t("Add a person", "নতুন কাউকে যোগ করুন")}>
                            <form onSubmit={submit} className="space-y-4">
                                <Field label={`${t("Name", "নাম")} *`}>
                                    <input
                                        className={fieldClass}
                                        required
                                        maxLength={255}
                                        value={form.data.name}
                                        onChange={(event) =>
                                            form.setData(
                                                "name",
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError message={form.errors.name} />
                                </Field>
                                <Field
                                    label={`${t("Email", "ইমেইল")} *`}
                                    hint={t(
                                        "They choose their own password from this email.",
                                        "এই ইমেইল থেকে তিনি নিজের পাসওয়ার্ড ঠিক করবেন।",
                                    )}
                                >
                                    <input
                                        type="email"
                                        className={fieldClass}
                                        required
                                        value={form.data.email}
                                        onChange={(event) =>
                                            form.setData(
                                                "email",
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError message={form.errors.email} />
                                </Field>
                                <Field
                                    label={t("Mobile number", "মোবাইল নম্বর")}
                                >
                                    <input
                                        type="tel"
                                        className={fieldClass}
                                        placeholder="01XXXXXXXXX"
                                        value={form.data.mobile}
                                        onChange={(event) =>
                                            form.setData(
                                                "mobile",
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError message={form.errors.mobile} />
                                </Field>
                                <Field label={`${t("Job", "কাজ")} *`}>
                                    <select
                                        className={fieldClass}
                                        value={form.data.job}
                                        onChange={(event) =>
                                            form.setData(
                                                "job",
                                                event.target.value as Job,
                                            )
                                        }
                                    >
                                        {jobs.map(([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={form.errors.job} />
                                </Field>
                                <Button disabled={form.processing}>
                                    <UserPlus />
                                    {t("Add", "যোগ করুন")}
                                </Button>
                            </form>
                        </Panel>

                        <div className="space-y-5">
                            <Panel
                                title={t("Your team", "আপনার টিম")}
                                bodyClassName="p-0 sm:p-0"
                            >
                                {staff.length === 0 ? (
                                    <p className="px-5 py-10 text-center text-sm text-muted-foreground">
                                        {t(
                                            "Nobody yet. Add your first receptionist or nurse.",
                                            "এখনো কেউ নেই। প্রথম রিসেপশনিস্ট বা নার্সকে যোগ করুন।",
                                        )}
                                    </p>
                                ) : (
                                    <ul className="divide-y divide-border">
                                        {staff.map((member) => (
                                            <li
                                                key={member.id}
                                                className="flex flex-col gap-3 p-4 sm:px-5 lg:flex-row lg:items-center"
                                            >
                                                <div className="min-w-0 flex-1">
                                                    <p className="font-semibold text-foreground">
                                                        {member.name}
                                                    </p>
                                                    <p className="text-sm break-words text-muted-foreground">
                                                        {[
                                                            member.email,
                                                            member.mobile,
                                                            member.invited &&
                                                                t(
                                                                    "Has not chosen a password yet",
                                                                    "এখনো পাসওয়ার্ড ঠিক করেননি",
                                                                ),
                                                        ]
                                                            .filter(Boolean)
                                                            .join(" · ")}
                                                    </p>
                                                </div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <select
                                                        aria-label={`${t("Job of", "কাজ:")} ${member.name}`}
                                                        className={`${fieldClass} w-auto`}
                                                        value={member.job ?? ""}
                                                        onChange={(event) =>
                                                            router.put(
                                                                route(
                                                                    "hospital.staff.update",
                                                                    member.id,
                                                                ),
                                                                {
                                                                    ...query,
                                                                    job: event
                                                                        .target
                                                                        .value,
                                                                },
                                                                {
                                                                    preserveScroll: true,
                                                                },
                                                            )
                                                        }
                                                    >
                                                        {jobs.map(
                                                            ([
                                                                value,
                                                                label,
                                                            ]) => (
                                                                <option
                                                                    key={value}
                                                                    value={
                                                                        value
                                                                    }
                                                                >
                                                                    {label}
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                    {member.invited && (
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                router.post(
                                                                    route(
                                                                        "hospital.staff.invite",
                                                                        member.id,
                                                                    ),
                                                                    query,
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            <Mail />
                                                            {t(
                                                                "Invite again",
                                                                "আবার আমন্ত্রণ",
                                                            )}
                                                        </Button>
                                                    )}
                                                    <ConfirmButton
                                                        question={t(
                                                            "Close this account? Press again",
                                                            "অ্যাকাউন্ট বন্ধ করবেন? আবার চাপুন",
                                                        )}
                                                        onConfirm={() =>
                                                            router.delete(
                                                                route(
                                                                    "hospital.staff.destroy",
                                                                    {
                                                                        member: member.id,
                                                                        ...query,
                                                                    },
                                                                ),
                                                                {
                                                                    preserveScroll: true,
                                                                },
                                                            )
                                                        }
                                                    >
                                                        <Trash2 />
                                                        {t("Remove", "বাদ দিন")}
                                                    </ConfirmButton>
                                                </div>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </Panel>
                            <Panel
                                title={t("Who can do what", "কে কী করতে পারেন")}
                            >
                                <ul className="list-disc space-y-1 pl-5 text-sm text-muted-foreground">
                                    <li>
                                        {t(
                                            "Receptionist: appointments, new patients at the desk and the OPD queue.",
                                            "রিসেপশনিস্ট: অ্যাপয়েন্টমেন্ট, ডেস্কে নতুন রোগী ও ওপিডি সিরিয়াল।",
                                        )}
                                    </li>
                                    <li>
                                        {t(
                                            "Nurse: the OPD queue and patient records. They can add documents and medical history, but not remove them or write discharge summaries.",
                                            "নার্স: ওপিডি সিরিয়াল ও রোগীর রেকর্ড। কাগজপত্র ও রোগের ইতিহাস যোগ করতে পারেন, তবে মুছতে বা ছাড়পত্র লিখতে পারেন না।",
                                        )}
                                    </li>
                                </ul>
                            </Panel>
                        </div>
                    </div>
                )}
            </section>
        </AppLayout>
    );
}

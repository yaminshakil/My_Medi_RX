import {
    ConfirmButton,
    Empty,
    Field,
    type Message,
    Notice,
    PageIntro,
    Panel,
    fieldClass,
} from "@/Components/patient/ui";
import { Badge } from "@/Components/ui/badge";
import { Button } from "@/Components/ui/button";
import AppLayout from "@/Layouts/app-layout";
import { useText } from "@/lib/bilingual";
import { Head, Link, router, useForm } from "@inertiajs/react";
import { HeartHandshake } from "lucide-react";
import { type FormEvent, useState } from "react";

type Props = {
    hasProfile: boolean;
    caregivers: {
        id: number;
        name: string | null;
        email: string;
        relationship: string;
        accepted: boolean;
    }[];
    shared: { id: number; name: string; accepted: boolean }[];
};

export default function Family({ hasProfile, caregivers, shared }: Props) {
    const { t } = useText();
    const [message, setMessage] = useState<Message>(null);
    const { data, setData, post, processing, errors, reset } = useForm({
        email: "",
        relationship: "",
    });

    const invite = (event: FormEvent) => {
        event.preventDefault();
        setMessage(null);
        post(route("patient.care.family.store"), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setMessage({
                    kind: "good",
                    text: t(
                        "Invitation sent. They see your medicines only after they accept.",
                        "আমন্ত্রণ পাঠানো হয়েছে। গ্রহণ করার পরেই তিনি আপনার ওষুধ দেখতে পাবেন।",
                    ),
                });
            },
            onError: ({ email, relationship }) =>
                setMessage({
                    kind: "bad",
                    text: t(
                        email ??
                            relationship ??
                            "Not sent. Please check the form.",
                        "পাঠানো যায়নি। ইমেইল ঠিক আছে কি না এবং আগে আমন্ত্রণ করেছেন কি না দেখুন।",
                    ),
                }),
        });
    };

    const remove = (id: number) =>
        router.delete(route("patient.care.family.destroy", id), {
            preserveScroll: true,
            onSuccess: () =>
                setMessage({
                    kind: "good",
                    text: t("Access ended.", "দেখার অনুমতি বন্ধ হয়েছে।"),
                }),
        });

    const title = t("Family access", "পরিবারের সঙ্গে শেয়ার");

    return (
        <AppLayout breadcrumbs={[{ title, href: "/patient/family" }]}>
            <Head title={title} />
            <div className="flex max-w-3xl flex-1 flex-col gap-6 p-4 md:p-6">
                <PageIntro icon={HeartHandshake} title={title}>
                    {t(
                        "Let a family member or caregiver see your active prescriptions and medicine times. They can only look, never change anything.",
                        "পরিবারের সদস্য বা সেবাদানকারীকে আপনার চলমান প্রেসক্রিপশন ও ওষুধের সময় দেখতে দিন। তাঁরা শুধু দেখতে পারবেন, কিছু বদলাতে পারবেন না।",
                    )}
                </PageIntro>
                <Notice message={message} />

                {shared.length > 0 && (
                    <Panel
                        title={t("Shared with you", "আপনার সঙ্গে শেয়ার করা")}
                    >
                        <ul className="grid gap-3">
                            {shared.map((person) => (
                                <li
                                    key={person.id}
                                    className="flex flex-wrap items-center justify-between gap-3 text-sm"
                                >
                                    <span className="font-medium text-foreground">
                                        {person.name}
                                    </span>
                                    <span className="flex gap-2">
                                        {person.accepted ? (
                                            <Button size="sm" asChild>
                                                <Link
                                                    href={route(
                                                        "patient.care.family.show",
                                                        person.id,
                                                    )}
                                                >
                                                    {t(
                                                        "See medicines",
                                                        "ওষুধ দেখুন",
                                                    )}
                                                </Link>
                                            </Button>
                                        ) : (
                                            <Button
                                                type="button"
                                                size="sm"
                                                onClick={() =>
                                                    router.post(
                                                        route(
                                                            "patient.care.family.accept",
                                                            person.id,
                                                        ),
                                                        {},
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                {t("Accept", "গ্রহণ করুন")}
                                            </Button>
                                        )}
                                        <ConfirmButton
                                            question={t("Sure?", "নিশ্চিত?")}
                                            onConfirm={() => remove(person.id)}
                                        >
                                            {person.accepted
                                                ? t("Leave", "ছেড়ে দিন")
                                                : t("Decline", "না")}
                                        </ConfirmButton>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                )}

                {hasProfile && (
                    <>
                        <Panel
                            title={t(
                                "Who can see your medicines",
                                "কারা আপনার ওষুধ দেখতে পারেন",
                            )}
                        >
                            {caregivers.length === 0 ? (
                                <Empty>
                                    {t(
                                        "Nobody but you and your doctors.",
                                        "আপনি ও আপনার ডাক্তার ছাড়া কেউ না।",
                                    )}
                                </Empty>
                            ) : (
                                <ul className="grid gap-3">
                                    {caregivers.map((person) => (
                                        <li
                                            key={person.id}
                                            className="flex flex-wrap items-center justify-between gap-3 text-sm"
                                        >
                                            <span className="min-w-0">
                                                <span className="font-medium break-words text-foreground">
                                                    {person.name ??
                                                        person.email}
                                                </span>
                                                <span className="block text-muted-foreground">
                                                    {person.relationship}
                                                </span>
                                            </span>
                                            <span className="flex items-center gap-2">
                                                <Badge variant="outline">
                                                    {person.accepted
                                                        ? t(
                                                              "Can see",
                                                              "দেখতে পারেন",
                                                          )
                                                        : t(
                                                              "Invited",
                                                              "আমন্ত্রিত",
                                                          )}
                                                </Badge>
                                                <ConfirmButton
                                                    question={t(
                                                        "Sure?",
                                                        "নিশ্চিত?",
                                                    )}
                                                    onConfirm={() =>
                                                        remove(person.id)
                                                    }
                                                >
                                                    {t("Remove", "সরান")}
                                                </ConfirmButton>
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Panel>

                        <Panel
                            title={t("Invite someone", "কাউকে আমন্ত্রণ করুন")}
                        >
                            <form
                                onSubmit={invite}
                                className="grid gap-4 sm:grid-cols-2"
                            >
                                <Field
                                    label={t("Their email", "তাঁর ইমেইল")}
                                    hint={
                                        errors.email ??
                                        t(
                                            "They sign in with this email.",
                                            "তিনি এই ইমেইল দিয়ে সাইন ইন করবেন।",
                                        )
                                    }
                                >
                                    <input
                                        type="email"
                                        required
                                        className={fieldClass}
                                        value={data.email}
                                        onChange={(event) =>
                                            setData("email", event.target.value)
                                        }
                                    />
                                </Field>
                                <Field
                                    label={t("Who are they?", "তিনি কে?")}
                                    hint={errors.relationship}
                                >
                                    <input
                                        required
                                        maxLength={50}
                                        className={fieldClass}
                                        placeholder={t(
                                            "e.g. Daughter, nurse",
                                            "যেমন মেয়ে, নার্স",
                                        )}
                                        value={data.relationship}
                                        onChange={(event) =>
                                            setData(
                                                "relationship",
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Button
                                    type="submit"
                                    className="sm:col-span-2 sm:justify-self-start"
                                    disabled={processing}
                                >
                                    {t("Send invitation", "আমন্ত্রণ পাঠান")}
                                </Button>
                            </form>
                        </Panel>
                    </>
                )}
            </div>
        </AppLayout>
    );
}

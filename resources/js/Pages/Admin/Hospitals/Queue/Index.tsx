import Panel from "@/Components/dashboard/Panel";
import StatCard from "@/Components/dashboard/StatCard";
import { Button } from "@/Components/ui/button";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";
import AppLayout from "@/Layouts/app-layout";
import { cn } from "@/lib/utils";
import { Head, router, usePage, usePoll } from "@inertiajs/react";
import {
    Check,
    Clock,
    Megaphone,
    MonitorPlay,
    Play,
    RotateCcw,
    SkipForward,
    Stethoscope,
    TriangleAlert,
    UserCheck,
    UsersRound,
    X,
} from "lucide-react";
import { type FormEvent, type ReactNode, useEffect, useState } from "react";

type Token = {
    id: number;
    token_number: number;
    priority: "normal" | "urgent";
    status: string;
    status_label: string;
    patient: string | null;
    patient_number: string | null;
    from_appointment: boolean;
    room: string | null;
    notes: string | null;
    checked_in_at: string | null;
    waiting_min: number | null;
};

type DoctorQueue = {
    doctor_id: number;
    chamber_id: number;
    name: string;
    chamber: string;
    room: string | null;
    current: Token | null;
    waiting: Token[];
    skipped: Token[];
    completed: number;
};

type Board = {
    doctors: DoctorQueue[];
    awaitingCheckIn: {
        id: number;
        time: string | null;
        patient: string | null;
        patient_number: string | null;
        doctor: string;
    }[];
    stats: {
        waiting: number;
        with_doctor: number;
        completed: number;
        skipped: number;
        average_wait_min: number | null;
        longest_wait_min: number | null;
    };
};

type PatientMatch = {
    id: number;
    name: string;
    patient_number: string;
    phone: string | null;
};

type Props = {
    hospital: { id: number; hospital_name: string } | null;
    hospitals: { id: number; hospital_name: string }[];
    today: string;
    board: Board | null;
};

type PageProps = {
    errors: Record<string, string>;
    flash: { message: { success: string | null; error: string | null } };
};

const minutes = (value: number | null) =>
    value === null ? "—" : `${value} min`;

export default function OpdQueue({ hospital, hospitals, today, board }: Props) {
    const { errors, flash } = usePage().props as unknown as PageProps;
    const hospitalId = hospitals.length > 0 && hospital ? hospital.id : null;
    const hospitalQuery = hospitalId ? { hospital_id: hospitalId } : {};

    usePoll(10000, { only: ["board"] });

    const act = (
        method: "post" | "patch",
        url: string,
        data: Record<string, unknown> = {},
    ) =>
        router[method](
            url,
            { ...hospitalQuery, ...data },
            {
                preserveScroll: true,
                preserveState: true,
            },
        );

    const tokenAction = (token: Token, action: string) =>
        act(
            "patch",
            route("hospital.queue.tokens.update", { token: token.id, action }),
        );

    const errorMessage =
        errors.queue ??
        errors.appointment_id ??
        errors.patient_id ??
        errors.chamber_id;

    return (
        <AppLayout>
            <Head title="OPD Queue" />

            <section className="mx-auto w-full max-w-[1600px] space-y-5 p-4 sm:p-6">
                <header className="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold text-foreground">
                            OPD Queue
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {hospital
                                ? `${hospital.hospital_name} · ${new Date(`${today}T00:00:00`).toLocaleDateString(undefined, { weekday: "long", day: "numeric", month: "long" })} · updates every 10 seconds`
                                : "Check patients in, call them to the doctor and track the waiting room."}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {hospitals.length > 0 && (
                            <select
                                aria-label="Hospital"
                                value={hospital?.id ?? ""}
                                onChange={(event) =>
                                    router.get(route("hospital.queue.index"), {
                                        hospital_id: event.target.value,
                                    })
                                }
                                className="h-9 rounded-md border border-input bg-background px-3 text-sm text-foreground shadow-xs"
                            >
                                {hospitals.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.hospital_name}
                                    </option>
                                ))}
                            </select>
                        )}
                        {hospital && (
                            <Button asChild variant="outline">
                                <a
                                    href={route(
                                        "hospital.queue.display",
                                        hospitalQuery,
                                    )}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <MonitorPlay />
                                    Waiting-room screen
                                </a>
                            </Button>
                        )}
                    </div>
                </header>

                {flash.message.success && !errorMessage && (
                    <Banner tone="success">{flash.message.success}</Banner>
                )}
                {errorMessage && <Banner tone="error">{errorMessage}</Banner>}

                {!board ? (
                    <Panel>
                        <p className="py-8 text-center text-sm text-muted-foreground">
                            There is no hospital to run a queue for yet.
                            Register a hospital first.
                        </p>
                    </Panel>
                ) : (
                    <>
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                            <StatCard
                                label="Waiting"
                                value={board.stats.waiting}
                                icon={UsersRound}
                                tone="amber"
                            />
                            <StatCard
                                label="With a doctor"
                                value={board.stats.with_doctor}
                                icon={Stethoscope}
                                tone="brand"
                            />
                            <StatCard
                                label="Seen today"
                                value={board.stats.completed}
                                icon={UserCheck}
                                tone="emerald"
                                hint={`${board.stats.skipped} skipped`}
                            />
                            <StatCard
                                label="Average wait"
                                value={minutes(board.stats.average_wait_min)}
                                icon={Clock}
                                tone="teal"
                                hint="Check-in to call"
                            />
                            <StatCard
                                label="Longest wait now"
                                value={minutes(board.stats.longest_wait_min)}
                                icon={TriangleAlert}
                                tone="rose"
                            />
                        </div>

                        <div className="grid gap-5 xl:grid-cols-[380px_minmax(0,1fr)]">
                            <div className="space-y-5">
                                <CheckInPanel
                                    board={board}
                                    onCheckIn={(appointmentId, priority) =>
                                        act(
                                            "post",
                                            route("hospital.queue.check-in"),
                                            {
                                                appointment_id: appointmentId,
                                                priority,
                                            },
                                        )
                                    }
                                />
                                <WalkInPanel
                                    doctors={board.doctors}
                                    hospitalId={hospitalId}
                                    errors={errors}
                                    onSubmit={(data) =>
                                        act(
                                            "post",
                                            route("hospital.queue.walk-in"),
                                            data,
                                        )
                                    }
                                />
                            </div>

                            {board.doctors.length === 0 ? (
                                <Panel>
                                    <p className="py-8 text-center text-sm text-muted-foreground">
                                        No doctors have a chamber at this
                                        hospital yet.
                                    </p>
                                </Panel>
                            ) : (
                                <div className="grid content-start gap-5 lg:grid-cols-2">
                                    {board.doctors.map((doctor) => (
                                        <DoctorCard
                                            key={doctor.doctor_id}
                                            doctor={doctor}
                                            onCallNext={() =>
                                                act(
                                                    "post",
                                                    route(
                                                        "hospital.queue.call-next",
                                                        {
                                                            doctor: doctor.doctor_id,
                                                        },
                                                    ),
                                                )
                                            }
                                            onAction={tokenAction}
                                        />
                                    ))}
                                </div>
                            )}
                        </div>
                    </>
                )}
            </section>
        </AppLayout>
    );
}

function Banner({
    tone,
    children,
}: {
    tone: "success" | "error";
    children: ReactNode;
}) {
    return (
        <div
            role={tone === "error" ? "alert" : "status"}
            className={cn(
                "rounded-lg border px-4 py-3 text-sm font-medium",
                tone === "success"
                    ? "border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-400/30 dark:bg-emerald-400/10 dark:text-emerald-200"
                    : "border-red-200 bg-red-50 text-red-800 dark:border-red-400/30 dark:bg-red-400/10 dark:text-red-200",
            )}
        >
            {children}
        </div>
    );
}

function CheckInPanel({
    board,
    onCheckIn,
}: {
    board: Board;
    onCheckIn: (appointmentId: number, priority: "normal" | "urgent") => void;
}) {
    return (
        <Panel
            title={`Today's appointments (${board.awaitingCheckIn.length})`}
            bodyClassName="p-0"
        >
            {board.awaitingCheckIn.length === 0 ? (
                <p className="px-5 py-6 text-sm text-muted-foreground">
                    Everyone booked for today has checked in.
                </p>
            ) : (
                <ul className="max-h-[360px] divide-y divide-border overflow-y-auto">
                    {board.awaitingCheckIn.map((appointment) => (
                        <li
                            key={appointment.id}
                            className="flex items-center gap-3 px-5 py-3"
                        >
                            <div className="min-w-0 flex-1">
                                <p className="truncate font-medium text-foreground">
                                    {appointment.patient ?? "Patient"}
                                </p>
                                <p className="truncate text-xs text-muted-foreground">
                                    {[
                                        appointment.time,
                                        appointment.doctor,
                                        appointment.patient_number,
                                    ]
                                        .filter(Boolean)
                                        .join(" · ")}
                                </p>
                            </div>
                            <Button
                                size="sm"
                                variant="outline"
                                title="Check in as urgent"
                                aria-label={`Check in ${appointment.patient} as urgent`}
                                onClick={() =>
                                    onCheckIn(appointment.id, "urgent")
                                }
                            >
                                <TriangleAlert />
                            </Button>
                            <Button
                                size="sm"
                                className="bg-[var(--btn-base-color)] hover:bg-[var(--btn-base-hover-color)]"
                                onClick={() =>
                                    onCheckIn(appointment.id, "normal")
                                }
                            >
                                Check in
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}

function WalkInPanel({
    doctors,
    hospitalId,
    errors,
    onSubmit,
}: {
    doctors: DoctorQueue[];
    hospitalId: number | null;
    errors: Record<string, string>;
    onSubmit: (data: Record<string, unknown>) => void;
}) {
    const [search, setSearch] = useState("");
    const [matches, setMatches] = useState<PatientMatch[]>([]);
    const [searching, setSearching] = useState(false);
    const [patient, setPatient] = useState<PatientMatch | null>(null);
    const [chamberId, setChamberId] = useState<number | "">(
        doctors[0]?.chamber_id ?? "",
    );
    const [priority, setPriority] = useState<"normal" | "urgent">("normal");
    const [notes, setNotes] = useState("");

    useEffect(() => {
        if (patient || search.trim().length < 3) {
            setMatches([]);
            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            setSearching(true);
            try {
                const params = new URLSearchParams({ search: search.trim() });
                if (hospitalId) {
                    params.set("hospital_id", String(hospitalId));
                }
                const response = await fetch(
                    `${route("hospital.queue.patients")}?${params}`,
                    {
                        headers: { Accept: "application/json" },
                        signal: controller.signal,
                    },
                );
                setMatches(response.ok ? (await response.json()).data : []);
            } catch {
                // A newer search replaced this one.
            } finally {
                setSearching(false);
            }
        }, 300);

        return () => {
            controller.abort();
            window.clearTimeout(timer);
        };
    }, [search, patient, hospitalId]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        onSubmit({
            patient_id: patient?.id,
            chamber_id: chamberId,
            priority,
            notes: notes || null,
        });
        setPatient(null);
        setSearch("");
        setNotes("");
        setPriority("normal");
    };

    return (
        <Panel title="Walk-in patient">
            <form onSubmit={submit} className="space-y-3">
                <div className="space-y-1.5">
                    <Label
                        htmlFor="walkin-search"
                        className="text-muted-foreground"
                    >
                        Patient
                    </Label>
                    {patient ? (
                        <div className="flex items-center justify-between rounded-md border border-border bg-muted px-3 py-2 text-sm">
                            <span>
                                <span className="font-medium text-foreground">
                                    {patient.name}
                                </span>
                                <span className="ml-2 text-muted-foreground">
                                    {patient.patient_number}
                                </span>
                            </span>
                            <button
                                type="button"
                                onClick={() => setPatient(null)}
                                className="text-muted-foreground hover:text-foreground"
                                aria-label="Choose a different patient"
                            >
                                <X className="size-4" />
                            </button>
                        </div>
                    ) : (
                        <>
                            <Input
                                id="walkin-search"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="Name, phone or patient number"
                                autoComplete="off"
                            />
                            <p className="text-xs text-muted-foreground">
                                {searching
                                    ? "Searching…"
                                    : "New to this hospital? Search by their exact phone or patient number."}
                            </p>
                            {matches.length > 0 && (
                                <ul className="divide-y divide-border rounded-md border border-border">
                                    {matches.map((match) => (
                                        <li key={match.id}>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setPatient(match)
                                                }
                                                className="flex w-full items-center justify-between px-3 py-2 text-left text-sm hover:bg-muted"
                                            >
                                                <span className="font-medium text-foreground">
                                                    {match.name}
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    {match.patient_number}
                                                    {match.phone
                                                        ? ` · ${match.phone}`
                                                        : ""}
                                                </span>
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {!searching &&
                                search.trim().length >= 3 &&
                                matches.length === 0 && (
                                    <p className="text-xs text-muted-foreground">
                                        No matching patient. Register them on
                                        the Patients page first.
                                    </p>
                                )}
                        </>
                    )}
                    {errors.patient_id && (
                        <p className="text-xs text-red-700 dark:text-red-300">
                            {errors.patient_id}
                        </p>
                    )}
                </div>

                <div className="grid grid-cols-[minmax(0,1fr)_auto] gap-3">
                    <div className="space-y-1.5">
                        <Label
                            htmlFor="walkin-doctor"
                            className="text-muted-foreground"
                        >
                            Doctor
                        </Label>
                        <select
                            id="walkin-doctor"
                            value={chamberId}
                            onChange={(event) =>
                                setChamberId(Number(event.target.value))
                            }
                            className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm text-foreground shadow-xs"
                        >
                            {doctors.map((doctor) => (
                                <option
                                    key={doctor.chamber_id}
                                    value={doctor.chamber_id}
                                >
                                    {doctor.name}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="space-y-1.5">
                        <Label
                            htmlFor="walkin-priority"
                            className="text-muted-foreground"
                        >
                            Priority
                        </Label>
                        <select
                            id="walkin-priority"
                            value={priority}
                            onChange={(event) =>
                                setPriority(
                                    event.target.value as "normal" | "urgent",
                                )
                            }
                            className="h-9 rounded-md border border-input bg-background px-3 text-sm text-foreground shadow-xs"
                        >
                            <option value="normal">Normal</option>
                            <option value="urgent">Urgent</option>
                        </select>
                    </div>
                </div>

                <div className="space-y-1.5">
                    <Label
                        htmlFor="walkin-notes"
                        className="text-muted-foreground"
                    >
                        Note (optional)
                    </Label>
                    <Input
                        id="walkin-notes"
                        value={notes}
                        maxLength={255}
                        onChange={(event) => setNotes(event.target.value)}
                        placeholder="e.g. fever, follow-up"
                    />
                </div>

                <Button
                    type="submit"
                    disabled={!patient || chamberId === ""}
                    className="w-full bg-[var(--btn-base-color)] hover:bg-[var(--btn-base-hover-color)]"
                >
                    Give token
                </Button>
            </form>
        </Panel>
    );
}

function DoctorCard({
    doctor,
    onCallNext,
    onAction,
}: {
    doctor: DoctorQueue;
    onCallNext: () => void;
    onAction: (token: Token, action: string) => void;
}) {
    const current = doctor.current;

    return (
        <Panel
            title={
                <span className="flex flex-col">
                    <span>{doctor.name}</span>
                    <span className="text-xs font-normal text-muted-foreground">
                        {[
                            doctor.room,
                            `${doctor.waiting.length} waiting`,
                            `${doctor.completed} seen`,
                        ]
                            .filter(Boolean)
                            .join(" · ")}
                    </span>
                </span>
            }
            actions={
                <Button
                    size="sm"
                    disabled={!!current || doctor.waiting.length === 0}
                    onClick={onCallNext}
                    className="bg-[var(--btn-base-color)] hover:bg-[var(--btn-base-hover-color)]"
                >
                    <Megaphone />
                    Call next
                </Button>
            }
            bodyClassName="space-y-4"
        >
            <div
                className={cn(
                    "rounded-lg border p-4",
                    current
                        ? "border-[color-mix(in_oklch,var(--base-color-text)_35%,transparent)] bg-[color-mix(in_oklch,var(--base-color-text)_8%,transparent)]"
                        : "border-dashed border-border",
                )}
            >
                {current ? (
                    <div className="flex flex-wrap items-center gap-4">
                        <TokenNumber token={current} large />
                        <div className="min-w-[9rem] flex-1">
                            <p className="truncate font-semibold text-foreground">
                                {current.patient}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {current.status_label}
                                {current.room ? ` · ${current.room}` : ""}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {current.status === "called" ? (
                                <>
                                    <Button
                                        size="sm"
                                        onClick={() =>
                                            onAction(current, "start")
                                        }
                                        className="bg-[var(--btn-base-color)] hover:bg-[var(--btn-base-hover-color)]"
                                    >
                                        <Play />
                                        Start
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            onAction(current, "requeue")
                                        }
                                        title="Put back in the queue"
                                    >
                                        <RotateCcw />
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            onAction(current, "skip")
                                        }
                                        title="Did not come in"
                                    >
                                        <SkipForward />
                                    </Button>
                                </>
                            ) : (
                                <Button
                                    size="sm"
                                    onClick={() =>
                                        onAction(current, "complete")
                                    }
                                    className="bg-emerald-700 text-white hover:bg-emerald-800"
                                >
                                    <Check />
                                    Finish
                                </Button>
                            )}
                        </div>
                    </div>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        {doctor.waiting.length > 0
                            ? "Ready for the next patient."
                            : "No one is waiting."}
                    </p>
                )}
            </div>

            {doctor.waiting.length > 0 && (
                <TokenList title="Waiting" tokens={doctor.waiting}>
                    {(token) => (
                        <>
                            <Button
                                size="sm"
                                variant="ghost"
                                disabled={!!current}
                                onClick={() => onAction(token, "call")}
                                title="Call this token now"
                            >
                                <Megaphone />
                            </Button>
                            <Button
                                size="sm"
                                variant="ghost"
                                onClick={() => onAction(token, "cancel")}
                                title="Remove from queue"
                            >
                                <X />
                            </Button>
                        </>
                    )}
                </TokenList>
            )}

            {doctor.skipped.length > 0 && (
                <TokenList title="Skipped" tokens={doctor.skipped} muted>
                    {(token) => (
                        <>
                            <Button
                                size="sm"
                                variant="ghost"
                                onClick={() => onAction(token, "requeue")}
                                title="Back to the queue"
                            >
                                <RotateCcw />
                            </Button>
                            <Button
                                size="sm"
                                variant="ghost"
                                onClick={() => onAction(token, "cancel")}
                                title="Remove from queue"
                            >
                                <X />
                            </Button>
                        </>
                    )}
                </TokenList>
            )}
        </Panel>
    );
}

function TokenList({
    title,
    tokens,
    muted,
    children,
}: {
    title: string;
    tokens: Token[];
    muted?: boolean;
    children: (token: Token) => ReactNode;
}) {
    return (
        <div>
            <h3 className="mb-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                {title}
            </h3>
            <ul className="divide-y divide-border">
                {tokens.map((token) => (
                    <li
                        key={token.id}
                        className={cn(
                            "flex items-center gap-3 py-2",
                            muted && "opacity-75",
                        )}
                    >
                        <TokenNumber token={token} />
                        <div className="min-w-0 flex-1">
                            <p className="truncate text-sm font-medium text-foreground">
                                {token.patient}
                            </p>
                            <p className="truncate text-xs text-muted-foreground">
                                {[
                                    token.priority === "urgent"
                                        ? "Urgent"
                                        : null,
                                    token.from_appointment
                                        ? "Appointment"
                                        : "Walk-in",
                                    token.waiting_min !== null
                                        ? `waiting ${token.waiting_min} min`
                                        : null,
                                    token.notes,
                                ]
                                    .filter(Boolean)
                                    .join(" · ")}
                            </p>
                        </div>
                        <div className="flex">{children(token)}</div>
                    </li>
                ))}
            </ul>
        </div>
    );
}

function TokenNumber({ token, large }: { token: Token; large?: boolean }) {
    return (
        <span
            className={cn(
                "inline-flex shrink-0 items-center justify-center rounded-md font-bold tabular-nums",
                large
                    ? "h-14 min-w-14 px-2 text-2xl"
                    : "h-9 min-w-9 px-1.5 text-sm",
                token.priority === "urgent"
                    ? "bg-red-600 text-white"
                    : "bg-muted text-foreground ring-1 ring-border",
            )}
            title={token.priority === "urgent" ? "Urgent" : undefined}
        >
            {token.token_number}
        </span>
    );
}

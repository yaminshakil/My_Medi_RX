import { Head, usePoll } from "@inertiajs/react";
import { Maximize } from "lucide-react";
import { useEffect, useRef, useState } from "react";

type DisplayDoctor = {
    doctor: string;
    room: string | null;
    now_serving: number | null;
    status: string | null;
    next: number[];
};

type Props = {
    hospital: { id: number; hospital_name: string };
    doctors: DisplayDoctor[];
};

/**
 * The waiting-room screen. It shows token numbers and rooms only, never
 * patient names, and highlights a doctor's panel for a few seconds when a
 * new token is called.
 */
export default function QueueDisplay({ hospital, doctors }: Props) {
    usePoll(5000, { only: ["doctors"] });

    const [clock, setClock] = useState(() => new Date());
    const [justCalled, setJustCalled] = useState<Set<string>>(new Set());
    const previous = useRef<Record<string, number | null>>({});

    useEffect(() => {
        const timer = window.setInterval(() => setClock(new Date()), 1000);
        return () => window.clearInterval(timer);
    }, []);

    useEffect(() => {
        const changed = doctors
            .filter(
                (doctor) =>
                    doctor.now_serving !== null &&
                    doctor.doctor in previous.current &&
                    previous.current[doctor.doctor] !== doctor.now_serving,
            )
            .map((doctor) => doctor.doctor);

        previous.current = Object.fromEntries(
            doctors.map((doctor) => [doctor.doctor, doctor.now_serving]),
        );

        if (changed.length === 0) {
            return;
        }

        setJustCalled(new Set(changed));
        const timer = window.setTimeout(() => setJustCalled(new Set()), 8000);
        return () => window.clearTimeout(timer);
    }, [doctors]);

    return (
        <div className="min-h-svh bg-slate-950 p-4 sm:p-6 text-white lg:p-10">
            <Head title="Waiting room" />

            <header className="mb-8 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p className="text-sm font-medium tracking-widest text-sky-300 uppercase">
                        Now serving
                    </p>
                    <h1 className="text-2xl font-bold break-words sm:text-3xl lg:text-4xl">
                        {hospital.hospital_name}
                    </h1>
                </div>
                <div className="flex items-center gap-4">
                    <p className="text-3xl font-semibold tabular-nums lg:text-5xl">
                        {clock.toLocaleTimeString(undefined, {
                            hour: "2-digit",
                            minute: "2-digit",
                        })}
                    </p>
                    <button
                        type="button"
                        onClick={() =>
                            document.documentElement.requestFullscreen?.()
                        }
                        className="rounded-md border border-white/20 p-2 text-white/80 hover:bg-white/10 hover:text-white"
                        aria-label="Show full screen"
                        title="Full screen"
                    >
                        <Maximize className="size-5" />
                    </button>
                </div>
            </header>

            {doctors.length === 0 ? (
                <p className="text-2xl text-white/80">
                    No doctors are seeing patients yet.
                </p>
            ) : (
                <div className="grid gap-6 md:grid-cols-2 2xl:grid-cols-3">
                    {doctors.map((doctor) => {
                        const highlighted = justCalled.has(doctor.doctor);

                        return (
                            <section
                                key={doctor.doctor}
                                className={`rounded-2xl border p-6 transition-colors duration-500 ${
                                    highlighted
                                        ? "border-amber-300 bg-amber-400/15"
                                        : "border-white/10 bg-white/5"
                                }`}
                                aria-live="polite"
                            >
                                <div className="flex items-start justify-between gap-4">
                                    <div className="min-w-0">
                                        <h2 className="truncate text-2xl font-semibold">
                                            {doctor.doctor}
                                        </h2>
                                        <p className="text-lg text-sky-200">
                                            {doctor.room ?? " "}
                                        </p>
                                    </div>
                                    {doctor.status === "called" && (
                                        <span className="rounded-full bg-amber-300 px-3 py-1 text-sm font-bold text-slate-950">
                                            Please come in
                                        </span>
                                    )}
                                </div>

                                <p
                                    className={`mt-4 text-8xl leading-none font-black tabular-nums ${
                                        doctor.now_serving === null
                                            ? "text-white/30"
                                            : ""
                                    } ${highlighted ? "animate-pulse text-amber-200" : ""}`}
                                >
                                    {doctor.now_serving ?? "—"}
                                </p>

                                <div className="mt-6 border-t border-white/10 pt-4">
                                    <p className="text-sm font-medium tracking-widest text-white/70 uppercase">
                                        Next
                                    </p>
                                    <p className="mt-1 flex flex-wrap gap-x-6 text-3xl font-semibold tabular-nums">
                                        {doctor.next.length > 0
                                            ? doctor.next.map((token) => (
                                                  <span key={token}>
                                                      {token}
                                                  </span>
                                              ))
                                            : "—"}
                                    </p>
                                </div>
                            </section>
                        );
                    })}
                </div>
            )}
        </div>
    );
}

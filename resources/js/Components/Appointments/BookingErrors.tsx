import { CircleAlert } from "lucide-react";

const bookingFields = [
    "chamber_id",
    "patient_id",
    "appointment_date",
    "appointment_time",
] as const;

/**
 * Shows why the server refused a booking (doctor on leave, outside duty hours,
 * slot already taken) next to the submit button.
 */
export default function BookingErrors({
    errors,
}: {
    errors: Partial<Record<string, string>>;
}) {
    const messages = bookingFields
        .map((field) => errors[field])
        .filter((message): message is string => Boolean(message));

    if (messages.length === 0) {
        return null;
    }

    return (
        <div
            role="alert"
            className="mb-4 flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/60 dark:text-red-200"
        >
            <CircleAlert
                className="mt-0.5 size-4 shrink-0"
                aria-hidden="true"
            />
            <ul className="space-y-1">
                {[...new Set(messages)].map((message) => (
                    <li key={message}>{message}</li>
                ))}
            </ul>
        </div>
    );
}

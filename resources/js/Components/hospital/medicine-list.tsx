/** What was prescribed and how to take it. */
export function MedicineList({
    medicines,
}: {
    medicines: { name: string; how: string }[];
}) {
    return medicines.length === 0 ? null : (
        <ul className="mt-2 list-disc space-y-0.5 pl-5 text-sm text-muted-foreground">
            {medicines.map((medicine, index) => (
                <li key={index}>
                    <span className="font-medium text-foreground">
                        {medicine.name}
                    </span>
                    {medicine.how && ` — ${medicine.how}`}
                </li>
            ))}
        </ul>
    );
}

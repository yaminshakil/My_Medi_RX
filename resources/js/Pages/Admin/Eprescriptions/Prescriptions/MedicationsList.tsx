import { Button } from "@/Components/ui/button";
import { useText } from "@/lib/bilingual";
import { type PrescribedMedicine, howLong, mealTime } from "@/lib/prescription";
import {
    type DragEndEvent,
    DndContext,
    KeyboardSensor,
    PointerSensor,
    closestCenter,
    useSensor,
    useSensors,
} from "@dnd-kit/core";
import {
    SortableContext,
    arrayMove,
    sortableKeyboardCoordinates,
    useSortable,
    verticalListSortingStrategy,
} from "@dnd-kit/sortable";
import { CSS } from "@dnd-kit/utilities";
import { GripVertical, Trash2 } from "lucide-react";

type Props = {
    medications: PrescribedMedicine[];
    onReorder: (medications: PrescribedMedicine[]) => void;
    onEdit: (index: number) => void;
    onRemove: (index: number) => void;
};

export default function MedicationsList({
    medications,
    onReorder,
    onEdit,
    onRemove,
}: Props) {
    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 5 } }),
        useSensor(KeyboardSensor, {
            coordinateGetter: sortableKeyboardCoordinates,
        }),
    );
    // Drag ids start at 1, because the library treats 0 as no id.
    const ids = medications.map((_, index) => index + 1);

    const drop = ({ active, over }: DragEndEvent) => {
        if (over && active.id !== over.id) {
            onReorder(
                arrayMove(
                    medications,
                    Number(active.id) - 1,
                    Number(over.id) - 1,
                ),
            );
        }
    };

    return (
        <DndContext
            sensors={sensors}
            collisionDetection={closestCenter}
            onDragEnd={drop}
        >
            <SortableContext items={ids} strategy={verticalListSortingStrategy}>
                <ol className="grid gap-3">
                    {medications.map((medicine, index) => (
                        <Item
                            key={ids[index]}
                            id={ids[index]}
                            medicine={medicine}
                            onEdit={() => onEdit(index)}
                            onRemove={() => onRemove(index)}
                        />
                    ))}
                </ol>
            </SortableContext>
        </DndContext>
    );
}

function Item({
    id,
    medicine,
    onEdit,
    onRemove,
}: {
    id: number;
    medicine: PrescribedMedicine;
    onEdit: () => void;
    onRemove: () => void;
}) {
    const { t, number, isBangla } = useText();
    const { attributes, listeners, setNodeRef, transform, transition } =
        useSortable({ id });

    return (
        <li
            ref={setNodeRef}
            style={{ transform: CSS.Transform.toString(transform), transition }}
            className="flex flex-wrap items-start justify-between gap-3 rounded-lg border bg-card p-4"
        >
            <div className="flex min-w-0 flex-1 basis-60 items-start gap-2">
                <button
                    type="button"
                    {...attributes}
                    {...listeners}
                    aria-label={t(
                        `Move ${medicine.brand_name}`,
                        `${medicine.brand_name} সরান`,
                    )}
                    className="mt-0.5 cursor-grab touch-none text-muted-foreground"
                >
                    <GripVertical className="size-5" aria-hidden="true" />
                </button>
                <div className="min-w-0 text-sm">
                    <p className="font-semibold text-foreground">
                        {number(id)}. {medicine.brand_name}{" "}
                        <span className="font-normal text-muted-foreground">
                            {medicine.strength} · {medicine.type}
                        </span>
                    </p>
                    <p className="text-foreground">
                        {[
                            medicine.dosage,
                            mealTime(medicine.meal_time, t),
                            howLong(medicine.duration, isBangla),
                        ]
                            .filter(Boolean)
                            .join(" · ")}
                    </p>
                    {medicine.advice && (
                        <p className="text-muted-foreground">
                            {medicine.advice}
                        </p>
                    )}
                </div>
            </div>
            <div className="flex gap-2">
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={onEdit}
                >
                    {t("Edit", "সম্পাদনা")}
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    aria-label={t(
                        `Remove ${medicine.brand_name}`,
                        `${medicine.brand_name} বাদ দিন`,
                    )}
                    onClick={onRemove}
                >
                    <Trash2
                        className="size-4 text-destructive"
                        aria-hidden="true"
                    />
                </Button>
            </div>
        </li>
    );
}

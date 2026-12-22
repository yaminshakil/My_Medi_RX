import DictateButton from "@/Components/dictate-button";
import { ConfirmButton } from "@/Components/patient/ui";
import { CommonModal } from "@/Components/CommonModal";
import { Button } from "@/Components/ui/button";
import { Input } from "@/Components/ui/input";
import { Textarea } from "@/Components/ui/textarea";
import {
    type DragEndEvent,
    closestCenter,
    DndContext,
    PointerSensor,
    useSensor,
    useSensors,
} from "@dnd-kit/core";
import {
    arrayMove,
    SortableContext,
    useSortable,
    verticalListSortingStrategy,
} from "@dnd-kit/sortable";
import { CSS } from "@dnd-kit/utilities";
import { useText } from "@/lib/bilingual";
import axios from "axios";
import { GripVertical } from "lucide-react";
import { useEffect, useState } from "react";

type Instruction = { id: number; text: string };

function SortableInstructionItem({
    inst,
    selectedInstructions,
    onSelect,
    onEdit,
    onDelete,
}: {
    inst: Instruction;
    selectedInstructions: string[];
    onSelect: (instruction: Instruction) => void;
    onEdit: (instruction: Instruction) => void;
    onDelete: (id: number) => void;
}) {
    const { t } = useText();
    const {
        attributes,
        listeners,
        setNodeRef,
        transform,
        transition,
        isDragging,
    } = useSortable({
        id: inst.id.toString(),
    });

    const style = {
        transform: CSS.Transform.toString(transform),
        transition,
    };

    const selected = selectedInstructions.includes(inst.text);

    return (
        <div
            ref={setNodeRef}
            style={style}
            className={`flex items-center justify-between gap-2 rounded-lg border p-2 text-sm text-foreground ${
                selected ? "border-primary bg-primary/10" : ""
            } ${isDragging ? "opacity-60" : ""}`}
        >
            <button
                type="button"
                {...attributes}
                {...listeners}
                aria-label={t("Move", "সরান")}
                className="cursor-grab touch-none rounded p-1 text-muted-foreground"
            >
                <GripVertical className="size-4" aria-hidden="true" />
            </button>
            <label className="flex min-w-0 flex-1 items-center gap-2">
                <input
                    type="checkbox"
                    className="size-4 shrink-0"
                    checked={selected}
                    onChange={() => onSelect(inst)}
                />
                <span className="min-w-0 break-words">{inst.text}</span>
            </label>
            <Button
                type="button"
                size="sm"
                variant="outline"
                onClick={() => onEdit(inst)}
            >
                {t("Edit", "সম্পাদনা")}
            </Button>
            <ConfirmButton
                question={t("Delete?", "মুছবেন?")}
                onConfirm={() => onDelete(inst.id)}
            >
                {t("Delete", "মুছুন")}
            </ConfirmButton>
        </div>
    );
}

/** Advice for the patient: written, spoken, or picked from the doctor's saved lines. */
export default function InstructionSelector({
    value,
    onChange,
}: {
    value: string;
    onChange: (text: string) => void;
}) {
    const { t } = useText();
    const selectedInstructions = value
        .split("\n")
        .map((line) => line.trim())
        .filter(Boolean);
    const [showInstructionModal, setShowInstructionModal] = useState(false);
    const [instructionList, setInstructionList] = useState<Instruction[]>([]);
    const [newInstruction, setNewInstruction] = useState("");
    const [editId, setEditId] = useState<number | null>(null);

    // Load instructions from API
    const loadInstructions = () => {
        axios
            .get("/admin/api/instructions")
            .then((res) => setInstructionList(res.data));
    };

    useEffect(() => {
        loadInstructions();
    }, []);

    // Dnd-kit sensors
    const sensors = useSensors(useSensor(PointerSensor));

    // Handle drag end (reordering)
    const handleDragEnd = (event: DragEndEvent) => {
        const { active, over } = event;
        if (!over || active.id === over.id) return;

        const oldIndex = instructionList.findIndex(
            (i) => i.id.toString() === active.id,
        );
        const newIndex = instructionList.findIndex(
            (i) => i.id.toString() === over.id,
        );
        const reordered = arrayMove(instructionList, oldIndex, newIndex);
        setInstructionList(reordered);

        // Persist new order to backend
        axios.post("/admin/api/instructions/reorder", {
            order: reordered.map((item) => item.id),
        });
    };

    const handleSelectInstruction = ({ text }: Instruction) =>
        onChange(
            (selectedInstructions.includes(text)
                ? selectedInstructions.filter((line) => line !== text)
                : [...selectedInstructions, text]
            ).join("\n"),
        );

    // Save / Update
    const handleSaveInstruction = () => {
        if (!newInstruction.trim()) return;
        if (editId) {
            axios
                .put(`/admin/api/instructions/${editId}`, {
                    text: newInstruction,
                })
                .then(() => {
                    setNewInstruction("");
                    setEditId(null);
                    loadInstructions();
                });
        } else {
            axios
                .post("/admin/api/instructions", { text: newInstruction })
                .then(() => {
                    setNewInstruction("");
                    loadInstructions();
                });
        }
    };

    const handleEditInstruction = (inst: Instruction) => {
        setNewInstruction(inst.text);
        setEditId(inst.id);
    };

    const handleDeleteInstruction = (id: number) => {
        axios
            .delete(`/admin/api/instructions/${id}`)
            .then(() => loadInstructions());
    };

    return (
        <div>
            <div className="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                <label
                    htmlFor="instructions"
                    className="text-sm font-semibold text-foreground"
                >
                    {t("Advice", "পরামর্শ")}
                </label>
                <span className="flex items-center gap-2">
                    <DictateButton
                        label={t("Advice", "পরামর্শ")}
                        value={value}
                        onChange={onChange}
                    />
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => setShowInstructionModal(true)}
                    >
                        {t("Saved advice", "সংরক্ষিত পরামর্শ")}
                    </Button>
                </span>
            </div>
            <Textarea
                id="instructions"
                rows={3}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                placeholder={t(
                    "One line for each piece of advice",
                    "প্রতি লাইনে একটি করে পরামর্শ",
                )}
            />

            {/* Modal */}
            <CommonModal
                onConfirm={() => setShowInstructionModal(false)}
                isOpen={showInstructionModal}
                onClose={() => setShowInstructionModal(false)}
                title={t("Saved advice", "সংরক্ষিত পরামর্শ")}
                confirmText={t("Done", "হয়ে গেছে")}
                cancelText={t("Close", "বন্ধ করুন")}
                onCancel={() => setShowInstructionModal(false)}
            >
                {/* Add/Edit */}
                <div className="mb-4 flex gap-2">
                    <Input
                        type="text"
                        className="flex-1 rounded-lg border px-2 py-1"
                        placeholder={t("New advice", "নতুন পরামর্শ")}
                        value={newInstruction}
                        onChange={(e) => setNewInstruction(e.target.value)}
                    />
                    <Button type="button" onClick={handleSaveInstruction}>
                        {editId
                            ? t("Update", "হালনাগাদ")
                            : t("Add", "যোগ করুন")}
                    </Button>
                </div>

                {/* Sortable List */}
                <DndContext
                    sensors={sensors}
                    collisionDetection={closestCenter}
                    onDragEnd={handleDragEnd}
                >
                    <SortableContext
                        items={instructionList.map((i) => i.id.toString())}
                        strategy={verticalListSortingStrategy}
                    >
                        <div className="max-h-64 space-y-2 overflow-y-auto">
                            {instructionList.map((inst) => (
                                <SortableInstructionItem
                                    key={inst.id}
                                    inst={inst}
                                    selectedInstructions={selectedInstructions}
                                    onSelect={handleSelectInstruction}
                                    onEdit={handleEditInstruction}
                                    onDelete={handleDeleteInstruction}
                                />
                            ))}
                        </div>
                    </SortableContext>
                </DndContext>
            </CommonModal>
        </div>
    );
}

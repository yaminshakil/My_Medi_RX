import ShowPerPage from "@/Components/ShowPerPage";
import { Button } from "@/Components/ui/button";
import { Input } from "@/Components/ui/input";
import { useText } from "@/lib/bilingual";
import { useWord } from "@/lib/words";
import { Plus, X } from "lucide-react";
import { useRef } from "react";

export default function PageHeader({
    data,
    perPageItem,
    handlePerPageChange,
    handleSearch,
    placeholder,
    handleReset,
    handleCreate,
    canCreate,
    CreateBtn = "Add New",
}) {
    const word = useWord();
    const { t } = useText();
    const box = useRef<HTMLInputElement>(null);

    // The clear button goes away once pressed, so typing carries on in the box.
    const clear = () => {
        handleReset();
        box.current?.focus();
    };

    return (
        <div className="flex flex-wrap items-center gap-4">
            <ShowPerPage
                perPageItem={perPageItem}
                handlePerPageChange={handlePerPageChange}
            />
            <div className="flex w-full md:w-1/3">
                <div className="flex-1">
                    <Input
                        ref={box}
                        type="text"
                        value={data.search}
                        onChange={handleSearch}
                        className="h-10"
                        placeholder={placeholder}
                        name="search"
                    />
                </div>
                {data.search && (
                    <Button
                        type="button"
                        variant="destructive"
                        onClick={clear}
                        className="ml-2 h-10 cursor-pointer"
                        aria-label={t("Clear search", "খোঁজা মুছুন")}
                    >
                        <X size={20} />
                    </Button>
                )}
            </div>

            <div className="ml-auto w-full sm:w-auto">
                {canCreate && (
                    <Button onClick={handleCreate} className="w-full">
                        <Plus className="mr-0 h-4 w-4" />
                        {word(CreateBtn)}
                    </Button>
                )}
            </div>
        </div>
    );
}

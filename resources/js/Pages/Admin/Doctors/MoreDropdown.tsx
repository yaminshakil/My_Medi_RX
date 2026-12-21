import { Button } from "@/Components/ui/button";
import { router } from "@inertiajs/react";
import { useEffect, useRef, useState } from "react";

interface DoctorSummary {
    uuid: string;
    featured: boolean;
    active: boolean;
}

export default function DoctorMoreDropdown({
    doctor,
    canManage,
}: {
    doctor: DoctorSummary;
    canManage: boolean;
}) {
    const [open, setOpen] = useState(false);
    const dropdownRef = useRef<HTMLDivElement>(null);

    // Close dropdown if clicked outside
    useEffect(() => {
        function handleClickOutside(event: MouseEvent): void {
            if (
                dropdownRef.current &&
                event.target instanceof Node &&
                !dropdownRef.current.contains(event.target)
            ) {
                setOpen(false);
            }
        }
        document.addEventListener("mousedown", handleClickOutside);
        return () =>
            document.removeEventListener("mousedown", handleClickOutside);
    }, []);

    // Toggle featured status
    const toggleFeatured = () => {
        router.post(route("doctors.toggleFeatured", doctor.uuid));
        setOpen(false);
    };

    // Toggle active status
    const toggleActive = () => {
        router.post(route("doctors.toggleActive", doctor.uuid));
        setOpen(false);
    };

    const viewDoctor = () => {
        router.get(route("doctors.show", doctor.uuid));
        setOpen(false);
    };

    return (
        <div className="relative inline-block" ref={dropdownRef}>
            {/* Button with vertical ... and More */}
            <Button
                onClick={() => setOpen(!open)}
                className="ml-2 cursor-pointer"
            >
                <span className="text-xl leading-none">⋮</span>
                <span className="text-xs">More</span>
            </Button>

            {/* Dropdown */}
            {open && (
                <div className="absolute right-0 z-50 mt-2 w-48 rounded-lg border bg-white shadow-lg">
                    <button
                        onClick={viewDoctor}
                        className="w-full px-4 py-2 text-left text-sm text-gray-700 hover:bg-gray-100"
                    >
                        View Details
                    </button>

                    {canManage && (
                        <>
                            <button
                                onClick={toggleFeatured}
                                className="w-full px-4 py-2 text-left text-sm text-gray-700 hover:bg-gray-100"
                            >
                                {doctor?.featured
                                    ? "Mark as Non Featured"
                                    : "Mark as Featured"}
                            </button>

                            <button
                                onClick={toggleActive}
                                className="w-full px-4 py-2 text-left text-sm text-gray-700 hover:bg-gray-100"
                            >
                                {doctor?.active
                                    ? "Mark as Inactive"
                                    : "Mark as Active"}
                            </button>
                        </>
                    )}
                </div>
            )}
        </div>
    );
}

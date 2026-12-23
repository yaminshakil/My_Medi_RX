import InputError from "@/Components/input-error";
import { Field, fieldClass } from "@/Components/patient/ui";
import { useText } from "@/lib/bilingual";
import axios from "axios";
import { useEffect, useState } from "react";

type Option = { id: number; name: string };

export type Assignment = {
    hospital_id: string;
    department_id: string;
    doctor_id: string;
    shift_id: string;
};

export type ShiftOption = Option & {
    hospital_id: number;
    start_time: string;
    end_time: string;
    is_active: boolean;
};

const items = (body: Option[] | { data?: Option[] }): Option[] =>
    Array.isArray(body) ? body : (body.data ?? []);

/** Loads a list again whenever its address changes; no address means an empty list. */
function useOptions(url: string | null) {
    const [state, setState] = useState<{
        options: Option[];
        loading: boolean;
        failed: boolean;
    }>({ options: [], loading: false, failed: false });

    useEffect(() => {
        let active = true;

        setState({ options: [], loading: url !== null, failed: false });

        if (url) {
            axios
                .get(url)
                .then(
                    ({ data }) =>
                        active &&
                        setState({
                            options: items(data),
                            loading: false,
                            failed: false,
                        }),
                )
                .catch(
                    () =>
                        active &&
                        setState({
                            options: [],
                            loading: false,
                            failed: true,
                        }),
                );
        }

        return () => {
            active = false;
        };
    }, [url]);

    return state;
}

/** Hospital, department, doctor and shift. Saved entries stay with their hospital. */
export default function DoctorAssignmentFields({
    hospitals,
    shifts,
    value,
    errors,
    lockHospital,
    showShift = true,
    onChange,
    onShift,
}: {
    hospitals: { id: number; hospital_name: string }[];
    shifts: ShiftOption[];
    value: Assignment;
    errors: Partial<Record<keyof Assignment, string>>;
    lockHospital: boolean;
    showShift?: boolean;
    onChange: (value: Assignment) => void;
    onShift: (shift: ShiftOption) => void;
}) {
    const { t } = useText();
    const departments = useOptions(
        value.hospital_id
            ? `/admin/api/hospitals/${value.hospital_id}/departments`
            : null,
    );
    const doctors = useOptions(
        value.hospital_id && value.department_id
            ? `/admin/api/departments/${value.department_id}/doctors?hospital_id=${value.hospital_id}`
            : null,
    );
    const hospitalShifts = shifts.filter(
        (shift) =>
            shift.hospital_id === Number(value.hospital_id) &&
            (shift.is_active || String(shift.id) === value.shift_id),
    );
    const loading = t("Loading…", "আনা হচ্ছে…");
    const choose = t("Choose", "বেছে নিন");
    const failed = t(
        "The list could not be loaded. Reload the page.",
        "তালিকা আনা যায়নি। পেজটি আবার লোড করুন।",
    );

    return (
        <>
            {hospitals.length > 1 && (
                <Field label={`${t("Hospital", "হাসপাতাল")} *`}>
                    <select
                        className={fieldClass}
                        required
                        disabled={lockHospital}
                        value={value.hospital_id}
                        onChange={(event) =>
                            onChange({
                                hospital_id: event.target.value,
                                department_id: "",
                                doctor_id: "",
                                shift_id: "",
                            })
                        }
                    >
                        <option value="">{choose}</option>
                        {hospitals.map((hospital) => (
                            <option key={hospital.id} value={hospital.id}>
                                {hospital.hospital_name}
                            </option>
                        ))}
                    </select>
                    <InputError message={errors.hospital_id} />
                </Field>
            )}
            <Field label={`${t("Department", "বিভাগ")} *`}>
                <select
                    className={fieldClass}
                    required
                    disabled={!value.hospital_id || departments.loading}
                    value={value.department_id}
                    onChange={(event) =>
                        onChange({
                            ...value,
                            department_id: event.target.value,
                            doctor_id: "",
                        })
                    }
                >
                    <option value="">
                        {departments.loading ? loading : choose}
                    </option>
                    {departments.options.map((department) => (
                        <option key={department.id} value={department.id}>
                            {department.name}
                        </option>
                    ))}
                </select>
                <InputError
                    message={
                        errors.department_id ??
                        (departments.failed ? failed : undefined)
                    }
                />
            </Field>
            <Field label={`${t("Doctor", "ডাক্তার")} *`}>
                <select
                    className={fieldClass}
                    required
                    disabled={!value.department_id || doctors.loading}
                    value={value.doctor_id}
                    onChange={(event) =>
                        onChange({ ...value, doctor_id: event.target.value })
                    }
                >
                    <option value="">
                        {doctors.loading ? loading : choose}
                    </option>
                    {doctors.options.map((doctor) => (
                        <option key={doctor.id} value={doctor.id}>
                            {doctor.name}
                        </option>
                    ))}
                </select>
                <InputError
                    message={
                        errors.doctor_id ??
                        (doctors.failed ? failed : undefined)
                    }
                />
                {value.department_id !== "" &&
                    !doctors.loading &&
                    !doctors.failed &&
                    doctors.options.length === 0 && (
                        <span className="text-xs text-muted-foreground">
                            {t(
                                "No doctor is in this department yet.",
                                "এই বিভাগে এখনো কোনো ডাক্তার নেই।",
                            )}
                        </span>
                    )}
            </Field>
            {showShift && (
                <Field label={t("Shift", "শিফট")}>
                    <select
                        className={fieldClass}
                        disabled={!value.hospital_id}
                        value={value.shift_id}
                        onChange={(event) => {
                            const shift = hospitalShifts.find(
                                (item) =>
                                    String(item.id) === event.target.value,
                            );

                            onChange({
                                ...value,
                                shift_id: event.target.value,
                            });

                            if (shift) {
                                onShift(shift);
                            }
                        }}
                    >
                        <option value="">{t("No shift", "শিফট নেই")}</option>
                        {hospitalShifts.map((shift) => (
                            <option key={shift.id} value={shift.id}>
                                {shift.name} ({shift.start_time.slice(0, 5)}–
                                {shift.end_time.slice(0, 5)})
                            </option>
                        ))}
                    </select>
                    <InputError message={errors.shift_id} />
                </Field>
            )}
        </>
    );
}

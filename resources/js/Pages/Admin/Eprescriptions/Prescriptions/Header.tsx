import { Button } from "@/Components/ui/button";
import { Link } from "@inertiajs/react";
import { Card, Select } from "antd";
import dayjs from "dayjs";
import { Repeat } from "lucide-react";

const { Option } = Select;

function searchHint(search: string, searching: boolean): string {
    if (search.trim().length < 3) {
        return "Type the patient's mobile number, for example 01712345678.";
    }

    return searching
        ? "Searching…"
        : "No patient found. Check the number, or ask the patient to register and complete their profile with it.";
}

export default function PatientAndAppointmentHeader({
    patients,
    data,
    selectPatient,
    patientSearch,
    setPatientSearch,
    searchingPatients,
    selectedPatient,
    quickAppointment,
}) {
    // While searching only matches are offered; otherwise the chosen patient.
    const options =
        patientSearch || !selectedPatient ? patients : [selectedPatient];

    return (
        <header className="flex h-auto flex-col items-center justify-between border-b bg-white px-6 py-3 align-middle shadow md:h-40 md:flex-row">
            <div className="flex flex-col items-center space-x-2 text-sm md:flex-row">
                <div className="flex-1 text-left">
                    <label htmlFor="patient" className="text-lg font-bold">
                        Find patient
                    </label>
                    <Select
                        id="patient"
                        allowClear
                        showSearch
                        style={{ width: "100%", minWidth: 280 }}
                        placeholder="Enter mobile number"
                        value={data.patient_id || undefined}
                        onChange={selectPatient}
                        searchValue={patientSearch}
                        onSearch={setPatientSearch}
                        loading={searchingPatients}
                        filterOption={false}
                        notFoundContent={
                            <p
                                role="status"
                                className="py-1 whitespace-normal text-foreground"
                            >
                                {searchHint(patientSearch, searchingPatients)}
                            </p>
                        }
                    >
                        {options.map((p) => (
                            <Option
                                key={p.id}
                                value={p.id}
                                name={p.name}
                                mobile={p.mobile}
                            >
                                {p.mobile} · {p.name}
                            </Option>
                        ))}
                    </Select>
                </div>
            </div>
            {selectedPatient?.prescriptions.length > 0 &&
                selectedPatient?.appointment?.id && (
                    <div className="mt-4">
                        <Link
                            href={route("prescriptions.followup", {
                                id: selectedPatient?.prescriptions[0]?.id,
                                appointment_id:
                                    selectedPatient?.appointment?.id,
                            })}
                            className="flex gap-2 rounded-lg bg-[var(--btn-base-color)] px-4 py-2 text-white hover:bg-[var(--btn-base-hover-color)]"
                            target="_blank"
                        >
                            <Repeat /> Followup Patient
                        </Link>
                    </div>
                )}
            <div className="flex items-center space-x-2 text-sm">
                {selectedPatient?.appointment ? (
                    <div className="text-left">
                        <label className="text-lg font-bold">
                            Selected Appointment
                        </label>

                        <Card
                            className="mt-4"
                            title={dayjs(
                                `${selectedPatient?.appointment?.appointmentdatetime}`,
                                "YYYY-MM-DD HH:mm",
                            ).format("YYYY-MM-DD")}
                            size="small"
                        >
                            <p>
                                <strong>Appointment No:</strong>{" "}
                                {
                                    selectedPatient?.appointment
                                        ?.appointment_number
                                }
                            </p>
                            <p>
                                <strong>Appointment Time:</strong>{" "}
                                {dayjs(
                                    `${selectedPatient?.appointment?.appointmentdatetime}`,
                                    "YYYY-MM-DD HH:mm",
                                ).format("hh:mm:ss A")}
                            </p>
                        </Card>
                    </div>
                ) : (
                    <div>
                        {selectedPatient && (
                            <Button
                                onClick={(e) => quickAppointment(e)}
                                type="button"
                            >
                                + Add Quick Appointment
                            </Button>
                        )}
                    </div>
                )}
            </div>
        </header>
    );
}

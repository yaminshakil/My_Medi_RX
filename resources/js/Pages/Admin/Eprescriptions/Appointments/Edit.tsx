import AppointmentCalendar from "@/Components/Appointments/AppointmentCalendar";
import AvailableTimeSlot from "@/Components/Appointments/AvailableTimeSlot";
import BookingErrors from "@/Components/Appointments/BookingErrors";
import EditPatientSearchSelect from "@/Components/Appointments/EditPatientSearchSelect";
import SelectChamber from "@/Components/Appointments/SelectChamber";
import UpdateBtn from "@/Components/Appointments/UpdateBtn";
import AppLayout from "@/Layouts/app-layout";
import { type BreadcrumbItem } from "@/types";
import { Head, useForm } from "@inertiajs/react";
import dayjs from "dayjs";
import { useEffect, useState } from "react";
import { useText } from "@/lib/bilingual";

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Edit Appointment", href: "/appointments" },
];

export default function Edit(props) {
    const { t } = useText();
    const [selectedChamber, setSelectedChamber] = useState(
        props.appointment.chamber,
    );

    const { data, setData, put, errors, processing } = useForm({
        doctor_id: props.appointment.doctor_id,
        patient_id: props.appointment.patient_id,
        chamber_id: props.appointment.chamber_id,
        appointment_date: props.appointment.appointment_date,
        appointment_time: props.appointment.appointment_time
            ? dayjs(
                  props.appointment.appointmentdatetime,
                  "YYYY-MM-DD HH:mm",
              ).format("HH:mm:ss")
            : "",
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        put(route("appointments.update", props.appointment.id), {
            onSuccess: () => console.log("Appointment booked!"),
        });
    };

    useEffect(() => {
        if (props.appointment.appointment_date) {
            setData(
                "appointment_date",
                dayjs(props.appointment.appointment_date).format("YYYY-MM-DD"),
            );
        }
    }, [props.appointment.appointment_date]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t("Book Appointment", "অ্যাপয়েন্টমেন্ট নিন")} />
            <div className="mx-auto w-full max-w-6xl p-6 xl:w-2/3">
                <h2 className="mb-6 text-2xl font-bold">
                    {t("Update Appointment with", "অ্যাপয়েন্টমেন্ট পরিবর্তন:")}{" "}
                    {props.appointment.doctor.name}
                </h2>

                {/* Chamber Selection */}
                <SelectChamber
                    data={data}
                    setData={setData}
                    chambers={props.appointment.doctor.chambers}
                    selectedChamber={selectedChamber}
                    setSelectedChamber={setSelectedChamber}
                />

                {/* Calendar */}
                {selectedChamber && (
                    <div className="mb-6 grid grid-cols-1 items-start gap-6 rounded-xl bg-white p-4 shadow lg:grid-cols-2">
                        <AppointmentCalendar
                            data={data}
                            setData={setData}
                            selectedChamber={selectedChamber}
                        />

                        <div className="w-full">
                            {props.patient_id == null && (
                                <EditPatientSearchSelect
                                    patient={props.appointment.patient}
                                    data={data}
                                    setData={setData}
                                />
                            )}
                        </div>
                    </div>
                )}

                {/* Time Slots */}
                {data.appointment_date && selectedChamber && (
                    <AvailableTimeSlot
                        data={data}
                        setData={setData}
                        selectedChamber={selectedChamber}
                        ignoreAppointmentId={props.appointment.id}
                    />
                )}

                {/* Submit */}
                <BookingErrors errors={errors} />
                {data.appointment_time && (
                    <UpdateBtn
                        handleSubmit={handleSubmit}
                        processing={processing}
                    />
                )}
            </div>
        </AppLayout>
    );
}

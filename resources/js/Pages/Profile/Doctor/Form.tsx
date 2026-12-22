import { useWord } from "@/lib/words";
import BmdcNumberField from "@/Components/bmdc-number-field";
import InputError from "@/Components/input-error";
import LogoCropper from "@/Components/LogoCropper";
import SpecialtiesSelect from "@/Components/SpecialtiesSelect";
import { Button } from "@/Components/ui/button";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";
import { Textarea } from "@/Components/ui/textarea";
import { LoaderCircle } from "lucide-react";
import { useText } from "@/lib/bilingual";

export default function Form({
    data,
    setData,
    errors,
    handleSubmit,
    processing,
    initialImage,
    setShowConfirm,
    is_delete,
    submitTitle,
    specialties,
}) {
    const { t } = useText();
    const word = useWord();
    return (
        <form
            role="form"
            onSubmit={handleSubmit}
            className="w-full p-4 shadow-md sm:rounded-lg"
        >
            <div className="grid w-full grid-cols-1 gap-4 md:grid-cols-3">
                <h1 className="col-span-1 text-left text-xl font-extrabold md:col-span-3">
                    {t("Profile", "প্রোফাইল")}
                </h1>
                {/* Left: Profile image */}
                <div className="rounded border p-4">
                    <Label>{t("Profile Image", "প্রোফাইলের ছবি")}</Label>
                    <LogoCropper
                        data={data}
                        setData={setData}
                        field="profile_image"
                        initialImage={initialImage}
                    />
                    <InputError message={errors.profile_image} />
                </div>

                {/* Middle: Basic info */}
                <div className="flex flex-col gap-4 rounded border p-4">
                    <div>
                        <Label htmlFor="phone">{t("Phone", "ফোন")}</Label>
                        <Input
                            id="phone"
                            type="text"
                            value={data.phone || ""}
                            onChange={(e) => setData("phone", e.target.value)}
                            disabled={processing}
                            placeholder={t("Phone", "ফোন")}
                        />
                        <InputError message={errors.phone} className="mt-2" />
                    </div>

                    <div>
                        <Label htmlFor="dob">
                            {t("Date of Birth", "জন্ম তারিখ")}
                        </Label>
                        <Input
                            id="dob"
                            type="date"
                            value={data.dob || ""}
                            onChange={(e) => setData("dob", e.target.value)}
                            disabled={processing}
                        />
                        <InputError message={errors.dob} className="mt-2" />
                    </div>

                    <div>
                        <Label htmlFor="gender">{t("Gender", "লিঙ্গ")}</Label>
                        <select
                            id="gender"
                            value={data.gender || ""}
                            onChange={(e) => setData("gender", e.target.value)}
                            disabled={processing}
                            className="w-full rounded-md border p-2"
                        >
                            <option value="">
                                {t("Select Gender", "লিঙ্গ বেছে নিন")}
                            </option>
                            <option value="male">{t("Male", "পুরুষ")}</option>
                            <option value="female">
                                {t("Female", "মহিলা")}
                            </option>
                            <option value="other">
                                {t("Other", "অন্যান্য")}
                            </option>
                        </select>
                        <InputError message={errors.gender} className="mt-2" />
                    </div>

                    <div>
                        <Label htmlFor="specialization">
                            {t("Specialization", "বিশেষজ্ঞতা")}
                        </Label>
                        <Input
                            id="specialization"
                            type="text"
                            value={data.specialization || ""}
                            onChange={(e) =>
                                setData("specialization", e.target.value)
                            }
                            disabled={processing}
                            placeholder={t("e.g. Cardiology", "যেমন হৃদরোগ")}
                        />
                        <InputError
                            message={errors.specialization}
                            className="mt-2"
                        />
                    </div>

                    <div>
                        <Label
                            htmlFor="speciality"
                            className="after:text-red-500 after:content-['*']"
                        >
                            {t("Specialties", "বিশেষায়িত বিভাগ")}
                        </Label>

                        <SpecialtiesSelect
                            groups={specialties} // your grouped specialties array
                            value={data.specialization_ids || []} // selected child ids
                            onChange={(val) =>
                                setData("specialization_ids", val)
                            }
                        />

                        {errors.specialization_ids && (
                            <InputError
                                className="mt-2 text-red-700"
                                message={errors.specialization_ids}
                            />
                        )}
                    </div>

                    <div>
                        <Label htmlFor="working_institute">
                            {t("Working Institute", "কর্মস্থল")}
                        </Label>
                        <Input
                            id="working_institute"
                            type="text"
                            value={data.working_institute || ""}
                            onChange={(e) =>
                                setData("working_institute", e.target.value)
                            }
                            disabled={processing}
                            placeholder={t(
                                "e.g. ABC Medical College Hospital",
                                "যেমন এবিসি মেডিকেল কলেজ হাসপাতাল",
                            )}
                        />
                        <InputError
                            message={errors.working_institute}
                            className="mt-2"
                        />
                    </div>

                    <div>
                        <Label htmlFor="designation">
                            {t("Designation", "পদবি")}
                        </Label>
                        <Input
                            id="designation"
                            type="text"
                            value={data.designation || ""}
                            onChange={(e) =>
                                setData("designation", e.target.value)
                            }
                            disabled={processing}
                            placeholder={t(
                                "e.g. Consultant",
                                "যেমন কনসালট্যান্ট",
                            )}
                        />
                        <InputError
                            message={errors.designation}
                            className="mt-2"
                        />
                    </div>
                </div>

                {/* Right: Doctor info */}
                <div className="flex flex-col gap-4 rounded border p-4">
                    <div>
                        <Label htmlFor="qualification">
                            {t("Qualification", "যোগ্যতা")}
                        </Label>
                        <Input
                            id="qualification"
                            type="text"
                            value={data.qualification || ""}
                            onChange={(e) =>
                                setData("qualification", e.target.value)
                            }
                            disabled={processing}
                            placeholder={t(
                                "e.g. MBBS, FCPS",
                                "যেমন এমবিবিএস, এফসিপিএস",
                            )}
                        />
                        <InputError
                            message={errors.qualification}
                            className="mt-2"
                        />
                    </div>

                    <BmdcNumberField
                        value={data.registration_no || ""}
                        onChange={(value) => setData("registration_no", value)}
                        error={errors.registration_no}
                        disabled={processing}
                    />

                    <div>
                        <Label htmlFor="experience_years">
                            {t("Experience (Years)", "অভিজ্ঞতা (বছর)")}
                        </Label>
                        <Input
                            id="experience_years"
                            type="number"
                            value={data.experience_years || ""}
                            onChange={(e) =>
                                setData(
                                    "experience_years",
                                    parseInt(e.target.value) || "",
                                )
                            }
                            disabled={processing}
                            placeholder={t(
                                "Years of experience",
                                "কত বছরের অভিজ্ঞতা",
                            )}
                        />
                        <InputError
                            message={errors.experience_years}
                            className="mt-2"
                        />
                    </div>

                    <div>
                        <Label htmlFor="facebook">
                            {t("Facebook", "ফেসবুক")}
                        </Label>
                        <Input
                            id="facebook"
                            placeholder={t("Facebook URL", "ফেসবুক লিংক")}
                            disabled={processing}
                            value={data.social.facebook || ""}
                            onChange={(e) =>
                                setData("social", {
                                    ...data.social,
                                    facebook: e.target.value,
                                })
                            }
                        />
                        <InputError
                            message={errors["social.facebook"]}
                            className="mt-2"
                        />
                    </div>

                    <div>
                        <Label htmlFor="linkedin">
                            {t("Linkedin", "লিংকডইন")}
                        </Label>
                        <Input
                            id="linkedin"
                            placeholder={t("Linkedin URL", "লিংকডইন লিংক")}
                            disabled={processing}
                            value={data.social.linkedin || ""}
                            onChange={(e) =>
                                setData("social", {
                                    ...data.social,
                                    linkedin: e.target.value,
                                })
                            }
                        />
                        <InputError
                            message={errors["social.linkedin"]}
                            className="mt-2"
                        />
                    </div>

                    <div>
                        <Label htmlFor="twitter">
                            {t("Twitter", "টুইটার")}
                        </Label>
                        <Input
                            id="twitter"
                            placeholder={t("Twitter URL", "টুইটার লিংক")}
                            disabled={processing}
                            value={data.social.twitter || ""}
                            onChange={(e) =>
                                setData("social", {
                                    ...data.social,
                                    twitter: e.target.value,
                                })
                            }
                        />
                        <InputError
                            message={errors["social.twitter"]}
                            className="mt-2"
                        />
                    </div>

                    <div className="flex items-center gap-1">
                        <Input
                            className="w-6"
                            id="active"
                            type="checkbox"
                            checked={data.active}
                            onChange={(e) =>
                                setData("active", e.target.checked)
                            }
                            disabled={processing}
                        />
                        <Label htmlFor="active">{t("Active", "চালু")}</Label>
                    </div>
                </div>
            </div>

            <div className="mt-4 w-full">
                <Label htmlFor="bio">{t("Bio", "পরিচিতি")}</Label>
                <Textarea
                    id="bio"
                    value={data.bio || ""}
                    onChange={(e) => setData("bio", e.target.value)}
                    disabled={processing}
                    placeholder={t("Short introduction", "সংক্ষিপ্ত পরিচয়")}
                />
                <InputError message={errors.bio} className="mt-2" />
            </div>

            <div className="mt-4 flex justify-start gap-2">
                <Button
                    type="submit"
                    className="mt-2 w-fit"
                    disabled={processing}
                >
                    {processing && (
                        <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />
                    )}
                    {word(submitTitle)}
                </Button>
                {is_delete && (
                    <Button
                        variant="destructive"
                        type="button"
                        onClick={() => {
                            setShowConfirm(true);
                        }}
                        className="mt-2 w-fit"
                    >
                        {t("Delete", "মুছুন")}
                    </Button>
                )}
            </div>
        </form>
    );
}

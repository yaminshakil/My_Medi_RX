import { useForm } from "@inertiajs/react";
import { FormEventHandler, useRef } from "react";

import InputError from "@/Components/input-error";
import { Button } from "@/Components/ui/button";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";

import HeadingSmall from "@/Components/heading-small";

import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from "@/Components/ui/dialog";
import { useText } from "@/lib/bilingual";

export default function DeleteUser() {
    const { t } = useText();
    const passwordInput = useRef<HTMLInputElement>(null);
    const {
        data,
        setData,
        delete: destroy,
        processing,
        reset,
        errors,
        clearErrors,
    } = useForm<Required<{ password: string }>>({ password: "" });

    const deleteUser: FormEventHandler = (e) => {
        e.preventDefault();

        destroy(route("profile.destroy"), {
            preserveScroll: true,
            onSuccess: () => closeModal(),
            onError: () => passwordInput.current?.focus(),
            onFinish: () => reset(),
        });
    };

    const closeModal = () => {
        clearErrors();
        reset();
    };

    return (
        <div className="space-y-6">
            <HeadingSmall
                title={t("Delete account", "অ্যাকাউন্ট মুছুন")}
                description={t(
                    "Delete your account and all of its resources",
                    "আপনার অ্যাকাউন্ট ও এর সব তথ্য মুছুন",
                )}
            />
            <div className="space-y-4 rounded-lg border border-red-100 bg-red-50 p-4 dark:border-red-200/10 dark:bg-red-700/10">
                <div className="relative space-y-0.5 text-red-700 dark:text-red-100">
                    <p className="font-medium">{t("Warning", "সতর্কতা")}</p>
                    <p className="text-sm">
                        {t(
                            "Please proceed with caution, this cannot be undone.",
                            "সাবধানে এগোন, এটি আর ফেরানো যাবে না।",
                        )}
                    </p>
                </div>

                <Dialog>
                    <DialogTrigger asChild>
                        <Button variant="destructive">
                            {t("Delete account", "অ্যাকাউন্ট মুছুন")}
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogTitle>
                            {t(
                                "Are you sure you want to delete your account?",
                                "আপনার অ্যাকাউন্ট মুছতে চান?",
                            )}
                        </DialogTitle>
                        <DialogDescription>
                            {t(
                                "You will not be able to sign in again, and your sign-in details, chats and backups are removed. Prescriptions and other records made by doctors, hospitals or pharmacies stay with them. Enter your password to confirm.",
                                "আর লগইন করা যাবে না এবং আপনার লগইনের তথ্য, চ্যাট ও ব্যাকআপ মুছে যাবে। ডাক্তার, হাসপাতাল বা ফার্মেসির তৈরি প্রেসক্রিপশন ও রেকর্ড তাঁদের কাছে থেকে যাবে। নিশ্চিত করতে পাসওয়ার্ড দিন।",
                            )}
                        </DialogDescription>
                        <form className="space-y-6" onSubmit={deleteUser}>
                            <div className="grid gap-2">
                                <Label htmlFor="password" className="sr-only">
                                    {t("Password", "পাসওয়ার্ড")}
                                </Label>

                                <Input
                                    id="password"
                                    type="password"
                                    name="password"
                                    ref={passwordInput}
                                    value={data.password}
                                    onChange={(e) =>
                                        setData("password", e.target.value)
                                    }
                                    placeholder={t("Password", "পাসওয়ার্ড")}
                                    autoComplete="current-password"
                                />

                                <InputError message={errors.password} />
                            </div>

                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button
                                        variant="secondary"
                                        onClick={closeModal}
                                    >
                                        {t("Cancel", "বাতিল")}
                                    </Button>
                                </DialogClose>

                                <Button
                                    variant="destructive"
                                    disabled={processing}
                                    asChild
                                >
                                    <button type="submit">
                                        {t(
                                            "Delete account",
                                            "অ্যাকাউন্ট মুছুন",
                                        )}
                                    </button>
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </div>
    );
}

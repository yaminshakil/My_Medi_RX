import MainForm from "@/Components/Form/MainForm";
import InputError from "@/Components/input-error";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";
import { useText } from "@/lib/bilingual";
import { router } from "@inertiajs/react";

interface FormProps {
    data: { name: string; permissions: string[] };
    setData: (key: string, value: unknown) => void;
    errors: Record<string, string>;
    handleSubmit: (e: React.FormEvent) => void;
    permissions: string[];
    permissionLabels?: Record<string, { en: string; bn: string }>;
    processing: boolean;
    submitTitle: string;
    heading: string;
}

export default function Form({
    data,
    setData,
    errors,
    handleSubmit,
    permissions,
    permissionLabels = {},
    processing,
    submitTitle,
    heading,
}: FormProps) {
    const { t } = useText();
    const groups: [string, string, string[]][] = [
        [
            t("Staff tasks", "স্টাফের কাজ"),
            t(
                "For sub-admins, moderators and support agents. Each one opens only its own page.",
                "সাব-অ্যাডমিন, মডারেটর ও সাপোর্ট এজেন্টের জন্য। প্রতিটি শুধু নিজের পাতা খোলে।",
            ),
            permissions.filter((name) => name in permissionLabels),
        ],
        [
            t("Other permissions", "অন্যান্য অনুমতি"),
            t(
                "Used by the main roles. Give them only to people you trust fully.",
                "মূল ভূমিকাগুলো ব্যবহার করে। শুধু পুরোপুরি বিশ্বস্ত ব্যক্তিকে দিন।",
            ),
            permissions.filter((name) => !(name in permissionLabels)),
        ],
    ];
    const handelCheckBoxChange = (permissionName, checked) => {
        if (checked) {
            setData("permissions", [...data.permissions, permissionName]);
        } else {
            setData(
                "permissions",
                data.permissions.filter((name) => name != permissionName),
            );
        }
    };

    const handleCancel = () => {
        router.visit(route("roles.index"));
    };

    return (
        <MainForm
            handleSubmit={handleSubmit}
            handleCancel={handleCancel}
            processing={processing}
            submitTitle={submitTitle}
        >
            <h1 className="items-start !text-left font-extrabold">{heading}</h1>
            <div className="grid gap-2">
                <Label htmlFor="name">Name</Label>
                <Input
                    id="name"
                    type="text"
                    required
                    autoFocus
                    tabIndex={1}
                    autoComplete="name"
                    value={data.name}
                    onChange={(e) => setData("name", e.target.value)}
                    disabled={processing}
                    placeholder="Name"
                />
                <InputError message={errors.name} className="mt-2" />
            </div>

            {groups.map(([title, hint, names]) => (
                <fieldset key={title} className="grid gap-3">
                    <legend className="mb-1 font-semibold text-foreground">
                        {title}
                    </legend>
                    <p className="text-sm text-muted-foreground">{hint}</p>
                    <div className="grid gap-2 sm:grid-cols-2">
                        {names.map((permission) => (
                            <label
                                key={permission}
                                className="flex items-start gap-2 rounded-md border p-3 text-sm text-foreground"
                            >
                                <input
                                    type="checkbox"
                                    className="mt-0.5 size-4 shrink-0 accent-primary"
                                    checked={data.permissions.includes(
                                        permission,
                                    )}
                                    onChange={(e) =>
                                        handelCheckBoxChange(
                                            permission,
                                            e.target.checked,
                                        )
                                    }
                                />
                                {permissionLabels[permission]
                                    ? t(
                                          permissionLabels[permission].en,
                                          permissionLabels[permission].bn,
                                      )
                                    : permission}
                            </label>
                        ))}
                    </div>
                </fieldset>
            ))}
            <InputError message={errors.permissions} />
        </MainForm>
    );
}

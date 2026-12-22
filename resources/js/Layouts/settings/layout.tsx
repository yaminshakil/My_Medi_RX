import Heading from "@/Components/heading";
import { Button } from "@/Components/ui/button";
import { Separator } from "@/Components/ui/separator";
import { cn } from "@/lib/utils";
import { type NavItem } from "@/types";
import { Link } from "@inertiajs/react";
import { type PropsWithChildren } from "react";
import { useText } from "@/lib/bilingual";
import { useWord } from "@/lib/words";

const sidebarNavItems: NavItem[] = [
    {
        title: "Profile",
        href: route("profile.edit"),
        icon: null,
    },
    {
        title: "Password",
        href: route("password.edit"),
        icon: null,
    },
    {
        title: "Fingerprint sign-in",
        href: route("devices.index"),
        icon: null,
    },
    {
        title: "Appearance",
        href: route("appearance"),
        icon: null,
    },
];

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { t } = useText();
    const word = useWord();
    // When server-side rendering, we only render the layout on the client...
    if (typeof window === "undefined") {
        return null;
    }

    const currentPath = window.location.pathname;

    return (
        <div className="px-4 py-6">
            <Heading
                title={t("Settings", "সেটিংস")}
                description={t(
                    "Manage your profile and account settings",
                    "আপনার প্রোফাইল ও অ্যাকাউন্ট সেটিংস",
                )}
            />

            <div className="flex flex-col space-y-8 lg:flex-row lg:space-y-0 lg:space-x-12">
                <aside className="w-full max-w-xl lg:w-48">
                    <nav className="flex flex-col space-y-1 space-x-0">
                        {sidebarNavItems.map((item, index) => (
                            <Button
                                key={`${item.href}-${index}`}
                                size="sm"
                                variant="ghost"
                                asChild
                                className={cn("w-full justify-start", {
                                    "bg-muted": currentPath === item.href,
                                })}
                            >
                                <Link href={item.href} prefetch>
                                    {word(item.title)}
                                </Link>
                            </Button>
                        ))}
                    </nav>
                </aside>

                <Separator className="my-6 md:hidden" />

                <div className="flex-1 md:max-w-2xl">
                    <section className="max-w-xl space-y-12">
                        {children}
                    </section>
                </div>
            </div>
        </div>
    );
}

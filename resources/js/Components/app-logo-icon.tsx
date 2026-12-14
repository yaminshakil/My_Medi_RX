import { ImgHTMLAttributes } from "react";

export default function AppLogoIcon({
    className = "",
    ...props
}: ImgHTMLAttributes<HTMLImageElement>) {
    return (
        <img
            src="/default/android-chrome-192x192.png"
            alt="MediRx"
            {...props}
            className={`object-contain ${className}`}
        />
    );
}

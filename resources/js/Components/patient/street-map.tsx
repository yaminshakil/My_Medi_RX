import { useText } from "@/lib/bilingual";
import { cn } from "@/lib/utils";
import { Minus, Plus } from "lucide-react";
import {
    type PointerEvent,
    useEffect,
    useLayoutEffect,
    useRef,
    useState,
} from "react";

const TILE = 256;
const MIN_ZOOM = 5;
const MAX_ZOOM = 18;

export type MapPlace = {
    id: string;
    name: string;
    latitude: number;
    longitude: number;
    color: string;
};

type Point = { latitude: number; longitude: number };

/** Position on the whole world map in pixels at a zoom level (Web Mercator). */
function toPixels({ latitude, longitude }: Point, zoom: number) {
    const size = TILE * 2 ** zoom;
    const sine = Math.sin((latitude * Math.PI) / 180);

    return {
        x: ((longitude + 180) / 360) * size,
        y: (0.5 - Math.log((1 + sine) / (1 - sine)) / (4 * Math.PI)) * size,
    };
}

function toPoint(x: number, y: number, zoom: number): Point {
    const size = TILE * 2 ** zoom;
    const angle = Math.PI * (1 - (2 * y) / size);

    return {
        latitude: (Math.atan(Math.sinh(angle)) * 180) / Math.PI,
        longitude: (x / size) * 360 - 180,
    };
}

/** An OpenStreetMap map that can be dragged and zoomed, with a pin for every place. */
export default function StreetMap({
    center,
    you,
    places,
    selectedId,
    onSelect,
    className,
    startZoom = 14,
    onPick,
}: {
    center: Point;
    you?: Point;
    places: MapPlace[];
    selectedId?: string | null;
    onSelect: (id: string) => void;
    className?: string;
    startZoom?: number;
    /** Called with the place that was tapped, when the map is used to pick one. */
    onPick?: (point: Point) => void;
}) {
    const { t } = useText();
    const frame = useRef<HTMLDivElement>(null);
    const drag = useRef<{ x: number; y: number } | null>(null);
    const start = useRef<{ x: number; y: number } | null>(null);
    const [size, setSize] = useState({ width: 0, height: 0 });
    const [zoom, setZoom] = useState(startZoom);
    const [middle, setMiddle] = useState(center);

    useLayoutEffect(() => {
        const element = frame.current!;
        const observer = new ResizeObserver(() =>
            setSize({
                width: element.clientWidth,
                height: element.clientHeight,
            }),
        );

        observer.observe(element);

        return () => observer.disconnect();
    }, []);

    useEffect(() => {
        setMiddle({ latitude: center.latitude, longitude: center.longitude });
    }, [center.latitude, center.longitude]);

    const origin = toPixels(middle, zoom);
    const left = origin.x - size.width / 2;
    const top = origin.y - size.height / 2;
    const count = 2 ** zoom;
    const tiles = [];

    for (
        let column = Math.floor(left / TILE);
        size.width > 0 && column * TILE < left + size.width;
        column++
    ) {
        for (
            let row = Math.max(0, Math.floor(top / TILE));
            row < count && row * TILE < top + size.height;
            row++
        ) {
            const wrapped = ((column % count) + count) % count;

            tiles.push(
                <img
                    key={`${zoom}/${column}/${row}`}
                    src={`https://tile.openstreetmap.org/${zoom}/${wrapped}/${row}.png`}
                    alt=""
                    draggable={false}
                    className="absolute max-w-none select-none dark:brightness-75"
                    style={{
                        width: TILE,
                        height: TILE,
                        left: column * TILE - left,
                        top: row * TILE - top,
                    }}
                />,
            );
        }
    }

    const position = (point: Point) => {
        const pixels = toPixels(point, zoom);

        return { left: pixels.x - left, top: pixels.y - top };
    };

    const move = (event: PointerEvent) => {
        if (!drag.current) {
            return;
        }

        const { x, y } = drag.current;

        drag.current = { x: event.clientX, y: event.clientY };
        setMiddle((current) => {
            const pixels = toPixels(current, zoom);

            return toPoint(
                pixels.x - (event.clientX - x),
                pixels.y - (event.clientY - y),
                zoom,
            );
        });
    };

    const changeZoom = (step: number) =>
        setZoom((current) =>
            Math.min(MAX_ZOOM, Math.max(MIN_ZOOM, current + step)),
        );

    return (
        <div
            ref={frame}
            role="application"
            aria-label={t("Map", "মানচিত্র")}
            className={cn(
                "relative touch-none overflow-hidden rounded-lg bg-muted",
                className,
            )}
        >
            <div
                className="absolute inset-0 cursor-grab active:cursor-grabbing"
                onPointerDown={(event) => {
                    event.currentTarget.setPointerCapture(event.pointerId);
                    drag.current = { x: event.clientX, y: event.clientY };
                    start.current = drag.current;
                }}
                onPointerMove={move}
                onPointerUp={(event) => {
                    const box = event.currentTarget.getBoundingClientRect();
                    const wasTap =
                        start.current !== null &&
                        Math.hypot(
                            event.clientX - start.current.x,
                            event.clientY - start.current.y,
                        ) < 5;

                    drag.current = null;

                    if (wasTap && onPick) {
                        onPick(
                            toPoint(
                                left + event.clientX - box.left,
                                top + event.clientY - box.top,
                                zoom,
                            ),
                        );
                    }
                }}
                onPointerCancel={() => (drag.current = null)}
            >
                {tiles}
            </div>

            {you && (
                <span
                    title={t("You are here", "আপনি এখানে")}
                    className="pointer-events-none absolute size-4 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-blue-600 shadow ring-4 ring-blue-600/30"
                    style={position(you)}
                />
            )}

            {places.map((place) => (
                <button
                    key={place.id}
                    type="button"
                    title={place.name}
                    aria-label={place.name}
                    aria-pressed={place.id === selectedId}
                    onClick={() => onSelect(place.id)}
                    className={cn(
                        "absolute -translate-x-1/2 -translate-y-full",
                        place.id === selectedId ? "z-10" : "",
                    )}
                    style={position(place)}
                >
                    <svg
                        viewBox="0 0 24 32"
                        className={
                            place.id === selectedId
                                ? "h-11 w-8 drop-shadow-lg"
                                : "h-8 w-6 drop-shadow"
                        }
                        aria-hidden="true"
                    >
                        <path
                            d="M12 31C12 31 23 19 23 12A11 11 0 1 0 1 12C1 19 12 31 12 31Z"
                            fill={place.color}
                            stroke="white"
                            strokeWidth="2"
                        />
                        <circle cx="12" cy="12" r="4" fill="white" />
                    </svg>
                </button>
            ))}

            <div className="absolute top-2 right-2 z-20 grid gap-1">
                <button
                    type="button"
                    aria-label={t("Zoom in", "বড় করুন")}
                    onClick={() => changeZoom(1)}
                    className="rounded-md border bg-card p-2 text-foreground shadow"
                >
                    <Plus className="size-4" aria-hidden="true" />
                </button>
                <button
                    type="button"
                    aria-label={t("Zoom out", "ছোট করুন")}
                    onClick={() => changeZoom(-1)}
                    className="rounded-md border bg-card p-2 text-foreground shadow"
                >
                    <Minus className="size-4" aria-hidden="true" />
                </button>
            </div>
            <a
                href="https://www.openstreetmap.org/copyright"
                target="_blank"
                rel="noopener noreferrer"
                className="absolute right-0 bottom-0 z-20 bg-white/90 px-1.5 text-[10px] text-slate-700"
            >
                © OpenStreetMap
            </a>
        </div>
    );
}

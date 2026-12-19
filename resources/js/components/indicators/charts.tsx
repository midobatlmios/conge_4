import { type ReactElement } from 'react';
import { Bar, BarChart, CartesianGrid, Line, LineChart, ResponsiveContainer, Tooltip, XAxis, YAxis, type TooltipContentProps } from 'recharts';

/**
 * Recharts charts for the « Indicateurs RH » page. Loaded with React.lazy from
 * that page only, so Recharts stays out of every other page's bundle.
 *
 * The page builds the points (label, values, tooltip lines already translated);
 * these components only draw them. Colours: categorical slots 1 and 2 (blue,
 * orange), each with its own dark-mode step, set as CSS variables below.
 * The plot itself is drawn left to right in every language (month order, axis
 * text); in Arabic the months run right to left and the axis moves right.
 */

export type ChartPoint = {
    label: string;
    /** Tooltip lines, the first one in bold. */
    details: string[];
    [key: string]: string | string[] | number | null;
};

export type Series = { key: string; name: string; slot: 1 | 2 };

interface ChartProps {
    data: ChartPoint[];
    /** Accessible name of the chart. */
    title: string;
    /** How a value reads on the axis. */
    format: (value: number) => string;
    rtl: boolean;
    height?: number;
    /** Charts with the same id show their tooltips together. */
    syncId?: string;
}

/** Series colours: light and dark steps of the same slot. */
const palette = '[--series-1:#257de0] [--series-2:#f47230] dark:[--series-1:#338ced] dark:[--series-2:#e76624]';
const tick = { fill: 'var(--muted-foreground)', fontSize: 12 };

function ChartTooltip({ active, payload, rtl }: Partial<TooltipContentProps<number, string>> & { rtl: boolean }) {
    const point = payload?.[0]?.payload as ChartPoint | undefined;
    if (!active || !point) return null;

    return (
        <div dir={rtl ? 'rtl' : 'ltr'} className="bg-popover text-popover-foreground max-w-56 rounded-md border px-2.5 py-1.5 text-xs shadow-md">
            <span className="block font-semibold">{point.label}</span>
            {point.details.map((line, i) => (
                <span key={line} className={`block ${i === 0 ? 'font-medium' : 'text-muted-foreground'}`}>
                    {line}
                </span>
            ))}
        </div>
    );
}

function Frame({ title, height, legend, children }: { title: string; height: number; legend?: Series[]; children: ReactElement }) {
    return (
        <figure aria-label={title} className={palette}>
            {legend && (
                <ul className="text-muted-foreground mb-2 flex flex-wrap gap-4 text-xs">
                    {legend.map((s) => (
                        <li key={s.key} className="flex items-center gap-1.5">
                            <span className="size-2.5 rounded-sm" style={{ background: `var(--series-${s.slot})` }} aria-hidden="true" />
                            {s.name}
                        </li>
                    ))}
                </ul>
            )}
            <div dir="ltr" style={{ height }}>
                <ResponsiveContainer width="100%" height="100%">
                    {children}
                </ResponsiveContainer>
            </div>
        </figure>
    );
}

function axes(format: (value: number) => string, rtl: boolean, allowDecimals: boolean) {
    return [
        <CartesianGrid key="grid" vertical={false} stroke="var(--border)" />,
        <XAxis key="x" dataKey="label" reversed={rtl} tick={tick} tickLine={false} axisLine={{ stroke: 'var(--border)' }} minTickGap={8} />,
        <YAxis
            key="y"
            orientation={rtl ? 'right' : 'left'}
            tick={tick}
            tickLine={false}
            axisLine={false}
            width={48}
            allowDecimals={allowDecimals}
            tickFormatter={format}
        />,
    ];
}

/** One measure over the months, as a 2px line with 8px dots. */
export function LineSeriesChart({ data, dataKey, title, format, rtl, height = 200, syncId }: ChartProps & { dataKey: string }) {
    return (
        <Frame title={title} height={height}>
            <LineChart data={data} syncId={syncId} margin={{ top: 8, right: 8, bottom: 0, left: 8 }}>
                {axes(format, rtl, true)}
                <Tooltip content={<ChartTooltip rtl={rtl} />} cursor={{ stroke: 'var(--border)' }} isAnimationActive={false} />
                <Line
                    type="linear"
                    dataKey={dataKey}
                    stroke="var(--series-1)"
                    strokeWidth={2}
                    dot={{ r: 4, fill: 'var(--series-1)', stroke: 'var(--card)', strokeWidth: 2 }}
                    activeDot={{ r: 5, fill: 'var(--series-1)', stroke: 'var(--card)', strokeWidth: 2 }}
                    connectNulls={false}
                    isAnimationActive={false}
                />
            </LineChart>
        </Frame>
    );
}

/** One or two measures over the months as columns (24px max, 4px rounded top, 2px apart); a legend for two. */
export function BarSeriesChart({ data, series, title, format, rtl, height = 200, syncId }: ChartProps & { series: Series[] }) {
    return (
        <Frame title={title} height={height} legend={series.length > 1 ? series : undefined}>
            <BarChart data={data} syncId={syncId} barGap={2} margin={{ top: 8, right: 8, bottom: 0, left: 8 }}>
                {axes(format, rtl, false)}
                <Tooltip content={<ChartTooltip rtl={rtl} />} cursor={{ fill: 'var(--muted)', opacity: 0.5 }} isAnimationActive={false} />
                {series.map((s) => (
                    <Bar
                        key={s.key}
                        dataKey={s.key}
                        name={s.name}
                        fill={`var(--series-${s.slot})`}
                        maxBarSize={24}
                        radius={[4, 4, 0, 0]}
                        isAnimationActive={false}
                    />
                ))}
            </BarChart>
        </Frame>
    );
}

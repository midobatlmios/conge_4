import { type Row } from './spec';

/** A sentence of the OpenAPI file, with its `code` between backquotes. */
export function Inline({ text }: { text: string }) {
    return text.split('`').map((part, i) =>
        i % 2 === 1 ? (
            <code key={i} className="text-foreground bg-muted rounded px-1 py-0.5 text-[0.9em] break-words">
                {part}
            </code>
        ) : (
            part
        ),
    );
}

/** A description of the OpenAPI file: one or more paragraphs. */
export function Paragraphs({ text }: { text: string }) {
    return text.split('\n\n').map((paragraph) => (
        <p key={paragraph}>
            <Inline text={paragraph} />
        </p>
    ));
}

/** Names and what they are, side by side; one above the other on a phone. */
export function Rows({ rows }: { rows: Row[] }) {
    return (
        <dl className="divide-y border-y text-sm">
            {rows.map(({ name, kind, text }) => (
                <div key={name} className="grid gap-x-6 gap-y-1 py-3 sm:grid-cols-[13rem_minmax(0,1fr)] print:break-inside-avoid">
                    <dt>
                        <code className="font-semibold break-words">{name}</code>
                        <span className="text-muted-foreground block">{kind}</span>
                    </dt>
                    {/* A line for each value of a list of codes. */}
                    <dd className="whitespace-pre-line">
                        <Inline text={text} />
                    </dd>
                </div>
            ))}
        </dl>
    );
}

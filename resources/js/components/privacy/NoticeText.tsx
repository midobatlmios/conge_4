/** One version of the notice, as written by App\Services\PrivacyNotices (French only). */
export type NoticeSection = { title: string; blocks: { text?: string; items?: string[] }[] };

/** The notice text, for the employee and for the Administrateur's list of versions. */
export function NoticeText({ content }: { content: NoticeSection[] }) {
    return (
        <div className="space-y-6" lang="fr" dir="ltr">
            {content.map((section) => (
                <section key={section.title} className="space-y-2">
                    <h2 className="text-base font-semibold">{section.title}</h2>
                    <div className="text-muted-foreground space-y-2 text-sm leading-relaxed">
                        {section.blocks.map((block, index) =>
                            block.items ? (
                                <ul key={index} className="list-disc space-y-1 ps-5">
                                    {block.items.map((item) => (
                                        <li key={item}>{item}</li>
                                    ))}
                                </ul>
                            ) : (
                                <p key={index}>{block.text}</p>
                            ),
                        )}
                    </div>
                </section>
            ))}
        </div>
    );
}

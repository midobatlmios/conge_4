/** What the documentation page reads of the OpenAPI file (resources/openapi/v1.json). */
export interface Schema {
    $ref?: string;
    type?: 'string' | 'integer' | 'number' | 'boolean' | 'array' | 'object';
    format?: string;
    nullable?: boolean;
    enum?: (string | null)[];
    default?: string | number;
    description?: string;
    properties?: Record<string, Schema>;
    items?: Schema;
}

export interface Parameter {
    $ref?: string;
    name: string;
    in: 'path' | 'query';
    required?: boolean;
    description: string;
    schema: Schema & { example?: string | number };
}

export interface Answer {
    $ref?: string;
    content: { 'application/json': { schema: Schema; example: unknown } };
}

export interface Operation {
    operationId: string;
    summary: string;
    description: string;
    /** The access the key needs (App\Enums\ApiPermission); none: any key. */
    'x-permission'?: string;
    /** The query of the example call, when the bare address is not a good one. */
    'x-example-query'?: string;
    parameters?: Parameter[];
    responses: Record<string, Answer>;
}

export interface Spec {
    info: { version: string };
    servers: { url: string }[];
    paths: Record<string, { get: Operation }>;
    components: Record<string, Record<string, unknown>>;
}

/** A line of a table: a parameter, a field of an answer, an error. */
export interface Row {
    name: string;
    kind: string;
    text: string;
}

/** The part a "#/components/schemas/Person" points to; anything else as it is. */
export function resolve<T extends { $ref?: string }>(spec: Spec, part: T): T {
    if (part.$ref === undefined) {
        return part;
    }
    const [, , group, name] = part.$ref.split('/');

    return spec.components[group][name] as T;
}

const FORMATS: Record<string, string> = { date: 'date', 'date-time': 'date et heure', email: 'e-mail', uri: 'adresse' };

const TYPES: Record<string, string> = { string: 'texte', integer: 'nombre entier', number: 'nombre', boolean: 'vrai ou faux', object: 'objet' };

/** "date ou null", "liste de codes": what a value looks like, in words. */
function inWords(spec: Spec, schema: Schema): string {
    const words = schema.items
        ? `liste de ${inWords(spec, resolve(spec, schema.items))}s`
        : schema.enum
          ? 'code'
          : (FORMATS[schema.format ?? ''] ?? TYPES[schema.type ?? 'object']);

    return schema.nullable ? `${words} ou null` : words;
}

export function parameterRows(spec: Spec, operation: Operation): Row[] {
    return (operation.parameters ?? []).map((part) => {
        const { name, required, description, schema } = resolve(spec, part);
        const kind = inWords(spec, resolve(spec, schema));

        return {
            name,
            kind: required ? `${kind}, obligatoire` : schema.default === undefined ? kind : `${kind}, par défaut ${schema.default}`,
            text: description,
        };
    });
}

/** The fields of an object, those of the objects inside it named "department.id". */
export function fieldRows(spec: Spec, schema: Schema, prefix = ''): Row[] {
    return Object.entries(resolve(spec, schema).properties ?? {}).flatMap(([name, part]) => {
        const field = resolve(spec, part);

        return [
            { name: prefix + name, kind: inWords(spec, field), text: field.description ?? '' },
            ...(field.properties ? fieldRows(spec, field, `${prefix}${name}.`) : []),
        ];
    });
}

/** The answer to a successful call: its example, and what is in « data ». */
export function answerOf(spec: Spec, operation: Operation): { example: unknown; isList: boolean; fields: Row[] } {
    const { schema, example } = resolve(spec, operation.responses['200']).content['application/json'];
    const data = resolve(spec, resolve(spec, schema).properties!.data);

    return { example, isList: data.items !== undefined, fields: fieldRows(spec, data.items ?? data) };
}

/** An address as it is called: "https://…/api/v1/employees/12". */
export function exampleUrl(spec: Spec, path: string, operation: Operation): string {
    const filled = (operation.parameters ?? [])
        .map((part) => resolve(spec, part))
        .filter((parameter) => parameter.in === 'path')
        .reduce((url, parameter) => url.replace(`{${parameter.name}}`, String(parameter.schema.example)), path);
    const query = operation['x-example-query'];

    return spec.servers[0].url + filled + (query ? `?${query}` : '');
}

/** The key is never a real one: the person puts theirs. */
export const curl = (url: string, key = 'VOTRE_CLE') => `curl -H "Authorization: Bearer ${key}" "${url}"`;

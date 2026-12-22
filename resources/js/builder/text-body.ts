import type { Copy } from './block-fields';
import type { BuilderDocument } from './components';

export type TextCopy = Omit<Copy, 'heading'> & {
    heading: string | null;
    bodyHtml?: string | null;
};
type TextBody = Pick<TextCopy, 'body' | 'bodyHtml'>;

const emptyBody = '<p></p>';

function plainBodyHtml(body: string | null) {
    return body
        ? `<p>${body
              .replaceAll('&', '&amp;')
              .replaceAll('<', '&lt;')
              .replaceAll('>', '&gt;')
              .replace(/\r\n?|\n/g, '<br>')}</p>`
        : emptyBody;
}

function plainBodyFromHtml(html: string) {
    const text = html
        .slice(3, -4)
        .replaceAll('<br>', '\n')
        .replaceAll('&lt;', '<')
        .replaceAll('&gt;', '>')
        .replaceAll('&amp;', '&');

    // Only collapse a single paragraph whose line breaks and text round-trip.
    return plainBodyHtml(text) === html ? text || null : undefined;
}

function mapTextBodies(
    document: BuilderDocument,
    update: (props: TextBody) => TextBody,
): BuilderDocument {
    const updateBlock = <Block extends { props: TextCopy }>(block: Block) => ({
        ...block,
        props: { ...block.props, ...update(block.props) },
    });

    return {
        ...document,
        content: document.content.map((block) => {
            if (block.type === 'Text') {
                return updateBlock(block);
            }

            if (block.type === 'Columns') {
                return {
                    ...block,
                    props: {
                        ...block.props,
                        left: block.props.left.map((widget) =>
                            widget.type === 'Text'
                                ? updateBlock(widget)
                                : widget,
                        ),
                        right: block.props.right.map((widget) =>
                            widget.type === 'Text'
                                ? updateBlock(widget)
                                : widget,
                        ),
                    },
                };
            }

            return block;
        }),
    };
}

export function prepareTextBodies(document: BuilderDocument) {
    return mapTextBodies(document, ({ body, bodyHtml }) => ({
        body,
        bodyHtml: bodyHtml ?? plainBodyHtml(body),
    }));
}

export function saveTextBodies(document: BuilderDocument) {
    return mapTextBodies(document, ({ body, bodyHtml }) => {
        if (bodyHtml == null || bodyHtml === plainBodyHtml(body)) {
            return { body, bodyHtml: undefined };
        }

        const plain = plainBodyFromHtml(bodyHtml);
        return plain === undefined
            ? { body: null, bodyHtml }
            : { body: plain, bodyHtml: undefined };
    });
}

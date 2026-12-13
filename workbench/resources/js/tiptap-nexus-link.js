// The application half of a custom TipTap node, as an application writes it:
// no import of @tiptap/core (the editor hands its own over), and the array form
// of the registry, which works whether this runs before or after the editor.
(window.WireTiptapExtensions ??= []).push([
    'nexusLink',
    ({ Node, mergeAttributes }) => Node.create({
        name: 'nexusLink',
        group: 'inline',
        inline: true,
        content: 'text*',
        addAttributes() {
            return {
                documentId: {
                    default: null,
                    parseHTML: (element) => element.getAttribute('data-document-id'),
                    renderHTML: (attributes) => ({ 'data-document-id': attributes.documentId }),
                },
            }
        },
        parseHTML() {
            return [{ tag: 'a[data-type="nexus-link"]' }]
        },
        renderHTML({ HTMLAttributes }) {
            return ['a', mergeAttributes({ 'data-type': 'nexus-link' }, HTMLAttributes), 0]
        },
        addCommands() {
            return {
                insertNexusLink: (documentId, text) => ({ commands }) => commands.insertContent({
                    type: 'nexusLink',
                    attrs: { documentId },
                    content: [{ type: 'text', text }],
                }),
            }
        },
    }),
    {
        command: ({ editor }) => editor.chain().focus().insertNexusLink('01hzy3k4m5n6p7q8r9s0t1v2w3', 'Ceník').run(),
    },
])

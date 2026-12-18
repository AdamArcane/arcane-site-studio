import { Link } from '@inertiajs/react';
import { ActionBar, Puck, setDeep, usePuck } from '@puckeditor/core';
import type { Overrides } from '@puckeditor/core';
import {
    ArrowLeft,
    ArrowUpRight,
    AppWindow,
    BriefcaseBusiness,
    CalendarDays,
    Check,
    ChevronDown,
    CircleHelp,
    Columns2,
    Eye,
    FileText,
    Globe2,
    History,
    Image,
    Images,
    Layers3,
    LayoutGrid,
    Link2,
    Mail,
    MapPin,
    MousePointer2,
    PanelLeft,
    PanelRight,
    PanelsTopLeft,
    Pencil,
    Phone,
    Play,
    Plus,
    Quote,
    RectangleEllipsis,
    Redo2,
    Search,
    Settings,
    SlidersHorizontal,
    Sparkles,
    Tags,
    Type,
    Undo2,
    Users,
    X,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import {
    useContext,
    useEffect,
    useRef,
    useState,
    useSyncExternalStore,
} from 'react';
import type { CSSProperties, Ref } from 'react';
import { AssetPicker } from '@/components/asset-picker';
import { Button } from '@/components/ui/button';
import { useIsMobile } from '@/hooks/use-mobile';
import { AssistantPanel } from './assistant-panel';
import type { AssistantDraft, AssistantPage } from './assistant-panel';
import { CanvasEditing } from './canvas-content';
import type { CanvasImageTarget } from './canvas-content';
import { OpenBlockInspector } from './block-placeholder';
import { PreviewScreen, screenOptions } from './block-presentation';
import type { BuilderDocument } from './components';
import './editor-workspace.css';
import { FieldRewrite } from './field-rewrite';
import { PageSettings } from './page-settings';
import { useHiddenSidebars } from './sidebar-visibility';
import { ToolPanelResizer, useToolPanelWidth } from './tool-panel-width';
import type { PageSettingsValues } from './page-settings';
import type { PagePublication } from './publish-page-dialog';

export type EditorPage = {
    title: string;
    slug: string;
    href: string;
    current: boolean;
};

type Props = {
    focusBlock?: { id: string };
    title: string;
    editorLabel: string;
    workspaceName: string;
    pages: EditorPage[];
    backUrl: string;
    backLabel: string;
    previewUrl?: string;
    assistant?: { page: AssistantPage; draft: AssistantDraft };
    pageSettings?: PageSettingsValues & {
        onSaved: (publication: Partial<PagePublication>) => void;
    };
    revisionsUrl?: string;
    saveLabel?: string;
    publishButton?: Ref<HTMLButtonElement>;
    liveUrl?: string | null;
    livePageLink?: Ref<HTMLAnchorElement>;
    actionDisabled: boolean;
    onRetrySave?: () => void;
    publishError?: string;
    onNavigate: () => boolean;
    onSave: () => void;
    status: string;
};

const SIDE_TAB = 'editor-side-tab';

// Where the sidebars stop sitting beside the canvas; see editor-workspace.css.
const NARROW = '(max-width: 1050px)';

function watchNarrow(onChange: () => void) {
    const query = window.matchMedia(NARROW);
    query.addEventListener('change', onChange);

    return () => query.removeEventListener('change', onChange);
}

const rail = [
    { name: 'Add', icon: Plus },
    { name: 'Layers', icon: Layers3 },
    { name: 'Settings', icon: Settings },
    { name: 'Pages', icon: FileText },
] as const;

const devices = [
    { name: 'Desktop', ...screenOptions[0] },
    { name: 'Tablet', ...screenOptions[1] },
    { name: 'Phone', ...screenOptions[2] },
] as const;

const blockIcons = {
    Hero: AppWindow,
    Text: Type,
    ImageText: PanelsTopLeft,
    Services: LayoutGrid,
    Gallery: Images,
    Testimonials: Quote,
    Faq: CircleHelp,
    BusinessInfo: BriefcaseBusiness,
    Pricing: Tags,
    Team: Users,
    ContactForm: Mail,
    CallToAction: MousePointer2,
    Image,
    ButtonGroup: RectangleEllipsis,
    SocialLinks: Link2,
    ClickToCall: Phone,
    Video: Play,
    Booking: CalendarDays,
    Map: MapPin,
    Columns: Columns2,
} satisfies Record<BuilderDocument['content'][number]['type'], LucideIcon>;

function BlockTileContent({ type, label }: { type: string; label: string }) {
    const Icon = blockIcons[type as keyof typeof blockIcons] ?? LayoutGrid;

    return (
        <>
            <Icon size={22} aria-hidden="true" />
            <span>{label}</span>
        </>
    );
}

function TapBlockPicker({ onInsert }: { onInsert: (type: string) => void }) {
    const { appState, config, dispatch, getPermissions } = usePuck();
    const { componentList } = appState.ui;
    const assigned = new Set(
        Object.values(componentList).flatMap(
            ({ components }) => components ?? [],
        ),
    );
    const categories = {
        ...componentList,
        other: {
            ...componentList.other,
            title: componentList.other?.title ?? 'Other',
            components:
                componentList.other?.components ??
                Object.keys(config.components).filter(
                    (type) => !assigned.has(type),
                ),
        },
    };

    return (
        <div className="editor-tap-blocks">
            {Object.entries(categories).map(([id, category]) => {
                if (
                    category.visible === false ||
                    !category.components?.length
                ) {
                    return null;
                }
                const expanded = category.expanded ?? true;
                const listId = `editor-tap-blocks-${id}`;

                return (
                    <div key={id}>
                        <h3>
                            <button
                                type="button"
                                className="editor-block-category"
                                aria-controls={listId}
                                aria-expanded={expanded}
                                onClick={() =>
                                    dispatch({
                                        type: 'setUi',
                                        ui: {
                                            componentList: {
                                                ...componentList,
                                                [id]: {
                                                    ...category,
                                                    expanded: !expanded,
                                                },
                                            },
                                        },
                                    })
                                }
                            >
                                {category.title ?? id}
                                <ChevronDown size={14} aria-hidden="true" />
                            </button>
                        </h3>
                        <ul id={listId} hidden={!expanded}>
                            {category.components.map((type) => (
                                <li key={type}>
                                    <button
                                        type="button"
                                        className="editor-block-tile"
                                        disabled={
                                            !getPermissions({ type }).insert
                                        }
                                        onClick={() => onInsert(type)}
                                    >
                                        <BlockTileContent
                                            type={type}
                                            label={
                                                config.components[type]
                                                    ?.label ?? type
                                            }
                                        />
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </div>
                );
            })}
        </div>
    );
}

export const editorOverrides = {
    fieldTypes: {
        text: ({ children, ...field }) => (
            <div className="editor-field relative">
                {children}
                <FieldRewrite {...field} />
            </div>
        ),
        textarea: ({ children, ...field }) => (
            <div className="editor-field relative">
                {children}
                <FieldRewrite {...field} />
            </div>
        ),
        richtext: ({ children, ...field }) => (
            <div className="editor-field relative">
                {children}
                <FieldRewrite {...field} />
            </div>
        ),
    },
    drawerItem: function BlockDrawerTile({ name }) {
        const { config, getPermissions } = usePuck();

        return (
            <div
                className="editor-block-tile"
                data-disabled={
                    !getPermissions({ type: name }).insert || undefined
                }
            >
                <BlockTileContent
                    type={name}
                    label={config.components[name]?.label ?? name}
                />
            </div>
        );
    },
    iframe: function CanvasFrame({ children, document }) {
        useEffect(() => {
            if (!document) {
                return;
            }

            function requireDragHandle(event: PointerEvent) {
                const target = event.target;
                if (
                    target &&
                    'closest' in target &&
                    typeof target.closest === 'function' &&
                    target.closest('[data-puck-component]') &&
                    !target.closest(
                        '[data-puck-drag-handle], [data-puck-overlay-portal]',
                    )
                ) {
                    // Puck attaches a drag sensor to the block as well as its grip.
                    event.stopPropagation();
                }
            }

            document.addEventListener('pointerdown', requireDragHandle, true);
            return () => {
                document.removeEventListener(
                    'pointerdown',
                    requireDragHandle,
                    true,
                );
            };
        }, [document]);

        return <>{children}</>;
    },
    actionBar: function BlockActions({
        label,
        parentAction,
        children,
        dragHandle,
    }) {
        const openInspector = useContext(OpenBlockInspector);
        const editLabel = `Edit ${label ?? 'block'}`;

        return (
            <ActionBar>
                <ActionBar.Group>
                    {parentAction}
                    {label && (
                        <div className="editor-action-block-label">
                            <ActionBar.Label label={label} />
                        </div>
                    )}
                </ActionBar.Group>
                <ActionBar.Group>
                    {openInspector && (
                        <div onPointerDown={(event) => event.preventDefault()}>
                            <ActionBar.Action
                                label={editLabel}
                                aria-label={editLabel}
                                onClick={() => openInspector()}
                            >
                                <Pencil size={16} aria-hidden="true" />
                            </ActionBar.Action>
                        </div>
                    )}
                    {children}
                </ActionBar.Group>
                {dragHandle && <ActionBar.Group>{dragHandle}</ActionBar.Group>}
            </ActionBar>
        );
    },
} satisfies Partial<Overrides>;

export function EditorWorkspace({
    focusBlock,
    title,
    editorLabel,
    workspaceName,
    pages,
    backUrl,
    backLabel,
    previewUrl,
    assistant,
    pageSettings,
    revisionsUrl,
    saveLabel = 'Save draft',
    publishButton,
    liveUrl,
    livePageLink,
    actionDisabled,
    onRetrySave,
    publishError,
    onNavigate,
    onSave,
    status,
}: Props) {
    const [tool, setTool] = useState<(typeof rail)[number]['name']>('Layers');
    const [device, setDevice] =
        useState<(typeof devices)[number]['name']>('Desktop');
    const isMobile = useIsMobile();
    const [toolsWidth, setToolsWidth] = useToolPanelWidth();
    const [hidden, setSidebarHidden] = useHiddenSidebars();
    const previewScreen = isMobile
        ? 'mobile'
        : (devices.find(({ name }) => name === device)?.key ?? null);
    const [panel, setPanel] = useState<'tools' | 'canvas' | 'inspector'>(
        'canvas',
    );
    // The right sidebar remembers its tab between pages and visits.
    const [sideTab, setSideTab] = useState<'edit' | 'assistant'>(() =>
        assistant && window.localStorage.getItem(SIDE_TAB) === 'assistant'
            ? 'assistant'
            : 'edit',
    );
    const [canvasImage, setCanvasImage] = useState<CanvasImageTarget | null>(
        null,
    );
    const toolHeading = useRef<HTMLHeadingElement>(null);
    const canvas = useRef<HTMLElement>(null);
    const inspectorHeading = useRef<HTMLHeadingElement>(null);
    const inspectorToggle = useRef<HTMLButtonElement>(null);
    const assistantToggle = useRef<HTMLButtonElement>(null);
    const {
        appState,
        selectedItem,
        config,
        dispatch,
        getSelectorForId,
        getItemById,
        getPermissions,
        history,
    } = usePuck();
    const previewing = appState.ui.previewMode === 'interactive';
    const assisting = sideTab === 'assistant';
    const narrow = useSyncExternalStore(
        watchNarrow,
        () => window.matchMedia(NARROW).matches,
        () => false,
    );
    // Beside the canvas the tab is enough; on small screens it must be open.
    const assistantShown =
        assisting && (narrow ? panel === 'inspector' : !hidden.inspector);
    // Small screens show one panel at a time; wider ones can hide either side.
    const toolsShown = narrow ? panel === 'tools' : !hidden.tools;
    const inspectorShown = narrow
        ? panel === 'inspector' && !assisting
        : !hidden.inspector;
    const emptyDraft = !previewing && appState.data.content.length === 0;
    const selection =
        selectedItem &&
        (config.components[selectedItem.type]?.label ?? selectedItem.type);

    function appendSection(componentType: string) {
        dispatch({
            type: 'insert',
            componentType,
            destinationIndex: appState.data.content.length,
            destinationZone: 'root:default-zone',
        });
        setPanel('canvas');
        requestAnimationFrame(() =>
            canvas.current?.focus({ preventScroll: true }),
        );
    }

    function togglePreview() {
        dispatch({
            type: 'setUi',
            ui: { previewMode: previewing ? 'edit' : 'interactive' },
        });
        setPanel('canvas');
    }

    function showSideTab(tab: 'edit' | 'assistant') {
        setSideTab(tab);
        window.localStorage.setItem(SIDE_TAB, tab);
    }

    function closeSidePanel() {
        setPanel('canvas');
        (assisting ? assistantToggle : inspectorToggle).current?.focus();
    }

    function viewBlock(id: string) {
        setPanel('canvas');
        requestAnimationFrame(() =>
            window.document
                .querySelector<HTMLIFrameElement>('.editor-canvas iframe')
                ?.contentDocument?.querySelector(
                    `[data-puck-component="${CSS.escape(id)}"]`,
                )
                ?.scrollIntoView({ block: 'center', behavior: 'smooth' }),
        );
    }

    function openBlockInspector(contentBlockId?: string, itemIndex?: number) {
        if (contentBlockId) {
            const itemSelector = getSelectorForId(contentBlockId);
            if (!itemSelector) {
                return;
            }
            const arrayState = appState.ui.arrayState;
            const items: unknown = getItemById(contentBlockId)?.props.items;
            const arrayId = `${contentBlockId}_array_items`;
            // Match Puck's stock array field IDs and preserve its IDs after reordering.
            const rows =
                arrayState[arrayId]?.items ??
                (Array.isArray(items)
                    ? items.map((_, index) => ({
                          _arrayId: `${arrayId}-${index}`,
                          _currentIndex: index,
                          _originalIndex: index,
                      }))
                    : []);
            const row =
                itemIndex === undefined
                    ? undefined
                    : rows.find(
                          ({ _currentIndex }) => _currentIndex === itemIndex,
                      );

            dispatch({
                type: 'setUi',
                ui: {
                    itemSelector,
                    fieldTab: 'Content',
                    ...(row && {
                        arrayState: {
                            ...arrayState,
                            [arrayId]: { items: rows, openId: row._arrayId },
                        },
                    }),
                },
            });
        }
        showSideTab('edit');
        setSidebarHidden('inspector', false);
        setPanel('inspector');
        requestAnimationFrame(() => inspectorHeading.current?.focus());
    }

    const showBlock = useRef(openBlockInspector);
    useEffect(() => {
        showBlock.current = openBlockInspector;
    });
    // A publish check, here or on another screen, asked for this block.
    useEffect(() => {
        const id =
            focusBlock?.id ??
            new URLSearchParams(window.location.search).get('block');
        if (!id) {
            return;
        }
        const frame = requestAnimationFrame(() => {
            showBlock.current(id);
            document
                .querySelector(`[data-puck-component="${CSS.escape(id)}"]`)
                ?.scrollIntoView({ block: 'center' });
        });

        return () => cancelAnimationFrame(frame);
    }, [focusBlock]);

    function openCanvasImage(target: CanvasImageTarget) {
        const item = getItemById(target.blockId);
        if (item && getPermissions({ item }).edit) {
            setCanvasImage(target);
        }
    }

    function saveCanvasImage(value: string | null) {
        if (!canvasImage) {
            return;
        }
        const { blockId, path } = canvasImage;
        const item = getItemById(blockId);
        const selector = getSelectorForId(blockId);
        if (item && selector && getPermissions({ item }).edit) {
            dispatch({
                type: 'replace',
                destinationIndex: selector.index,
                destinationZone: selector.zone,
                data: { ...item, props: setDeep(item.props, path, value) },
            });
        }
    }

    return (
        <div
            className="editor-workspace"
            data-panel={panel}
            data-preview={previewing}
            data-hide-tools={hidden.tools}
            data-hide-inspector={hidden.inspector}
        >
            <header className="editor-top">
                <div className="editor-identity">
                    <Link
                        href={backUrl}
                        onBefore={onNavigate}
                        aria-label={backLabel}
                        title={backLabel}
                        className="editor-icon"
                    >
                        <ArrowLeft size={17} />
                    </Link>
                    <div className="min-w-0">
                        <p className="editor-project" title={workspaceName}>
                            {workspaceName}
                        </p>
                        <h1 className="editor-title" title={title}>
                            {title}
                        </h1>
                    </div>
                </div>
                <div className="editor-actions">
                    <div className="editor-status">
                        <p role="status">{status}</p>
                        {onRetrySave && (
                            <button
                                type="button"
                                className="underline underline-offset-2"
                                onClick={onRetrySave}
                            >
                                Retry save
                            </button>
                        )}
                        {publishError && (
                            <p role="alert" className="text-destructive">
                                {publishError}
                            </p>
                        )}
                    </div>
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        onClick={togglePreview}
                        aria-pressed={previewing}
                    >
                        <Eye />
                        {previewing ? 'Edit canvas' : 'Preview'}
                    </Button>
                    <Button
                        ref={publishButton}
                        type="button"
                        size="sm"
                        onClick={onSave}
                        disabled={actionDisabled}
                        className="editor-save"
                    >
                        {publishButton ? <Globe2 /> : <Check />}
                        {saveLabel}
                    </Button>
                </div>
            </header>
            <div className="editor-toolbar">
                <div className="editor-context">
                    <button
                        type="button"
                        className="editor-icon editor-mobile-toggle"
                        aria-label="Toggle page tools"
                        title={
                            toolsShown ? 'Hide page tools' : 'Show page tools'
                        }
                        aria-pressed={toolsShown}
                        onClick={() => {
                            if (narrow) {
                                setPanel(toolsShown ? 'canvas' : 'tools');
                            } else {
                                setSidebarHidden('tools', toolsShown);
                            }
                        }}
                    >
                        <PanelLeft size={16} />
                    </button>
                    <FileText size={15} className="editor-context-icon" />
                    <span className="truncate">{editorLabel}</span>
                </div>
                {!isMobile && (
                    <div
                        className="editor-devices"
                        role="group"
                        aria-label="Canvas viewport"
                    >
                        {devices.map(({ name, icon: Icon }) => (
                            <button
                                type="button"
                                key={name}
                                aria-label={name}
                                aria-pressed={device === name}
                                title={name}
                                onClick={() => {
                                    setDevice(name);
                                    setPanel('canvas');
                                }}
                            >
                                <Icon size={15} />
                                <span>{name}</span>
                            </button>
                        ))}
                    </div>
                )}
                <div className="editor-utilities">
                    {liveUrl && (
                        <a
                            ref={livePageLink}
                            href={liveUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="editor-icon"
                            aria-label="View live page"
                            title="View live page"
                        >
                            <Globe2 size={16} />
                        </a>
                    )}
                    {/* Wider screens use the right sidebar's Assistant tab. */}
                    {assistant && !previewing && narrow && (
                        <Button
                            ref={assistantToggle}
                            type="button"
                            variant="outline"
                            size="sm"
                            aria-label="Assistant"
                            aria-controls="editor-side-panel"
                            aria-pressed={assistantShown}
                            title="Assistant"
                            onClick={() => {
                                if (assistantShown) {
                                    showSideTab('edit');
                                    setPanel('canvas');
                                } else {
                                    showSideTab('assistant');
                                    setPanel('inspector');
                                }
                            }}
                        >
                            <Sparkles />
                            <span className="hidden sm:inline">Assistant</span>
                        </Button>
                    )}
                    {revisionsUrl && (
                        <Link
                            href={revisionsUrl}
                            onBefore={onNavigate}
                            className="editor-icon"
                            aria-label="Revision history"
                            title="Revision history"
                        >
                            <History size={16} />
                        </Link>
                    )}
                    {previewUrl && (
                        <a
                            href={previewUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="editor-icon"
                            aria-label="Open saved preview"
                            title="Open saved preview"
                        >
                            <ArrowUpRight size={16} />
                        </a>
                    )}
                    <button
                        type="button"
                        className="editor-icon editor-history"
                        aria-label="Undo"
                        title="Undo"
                        disabled={!history.hasPast || previewing}
                        onClick={history.back}
                    >
                        <Undo2 size={16} />
                    </button>
                    <button
                        type="button"
                        className="editor-icon editor-history"
                        aria-label="Redo"
                        title="Redo"
                        disabled={!history.hasFuture || previewing}
                        onClick={history.forward}
                    >
                        <Redo2 size={16} />
                    </button>
                    <button
                        ref={inspectorToggle}
                        type="button"
                        className="editor-icon editor-mobile-toggle"
                        aria-label="Toggle inspector"
                        title={
                            inspectorShown ? 'Hide inspector' : 'Show inspector'
                        }
                        aria-pressed={inspectorShown}
                        onClick={() => {
                            // The wide-screen button hides whichever tab is up.
                            if (!narrow) {
                                setSidebarHidden('inspector', inspectorShown);
                                return;
                            }
                            showSideTab('edit');
                            setPanel(inspectorShown ? 'canvas' : 'inspector');
                        }}
                    >
                        {narrow ? (
                            <SlidersHorizontal size={16} />
                        ) : (
                            <PanelRight size={16} />
                        )}
                    </button>
                </div>
            </div>

            <div
                className="editor-body"
                style={
                    {
                        '--editor-tools-width': `${toolsWidth}px`,
                    } as CSSProperties
                }
            >
                <aside
                    className="editor-sidebar"
                    aria-label="Page editing tools"
                >
                    <nav className="editor-rail" aria-label="Page tools">
                        {rail
                            .filter(
                                ({ name }) =>
                                    name !== 'Settings' || pageSettings,
                            )
                            .map(({ name, icon: Icon }) => (
                                <button
                                    type="button"
                                    key={name}
                                    data-last={name === 'Pages' || undefined}
                                    aria-pressed={
                                        tool === name &&
                                        (narrow || !hidden.tools)
                                    }
                                    onClick={() => {
                                        setTool(name);
                                        setSidebarHidden('tools', false);
                                    }}
                                >
                                    <Icon size={18} />
                                    {name}
                                </button>
                            ))}
                    </nav>
                    <section
                        className="editor-tool-panel"
                        aria-labelledby="editor-tool-title"
                    >
                        <div className="editor-panel-header">
                            <h2
                                id="editor-tool-title"
                                ref={toolHeading}
                                tabIndex={-1}
                            >
                                {tool === 'Add'
                                    ? 'Add blocks'
                                    : tool === 'Pages'
                                      ? 'Switch page'
                                      : tool === 'Settings'
                                        ? 'Page settings'
                                        : tool}
                            </h2>
                        </div>
                        {tool === 'Pages' && (
                            <PageNavigation
                                pages={pages}
                                onNavigate={onNavigate}
                            />
                        )}
                        {tool === 'Layers' &&
                            (emptyDraft ? (
                                <p className="editor-placeholder">
                                    Page blocks will appear here as you add
                                    them.
                                </p>
                            ) : (
                                <Puck.Outline />
                            ))}
                        {tool === 'Add' && (
                            <>
                                <div className="editor-draggable-blocks">
                                    <Puck.Components />
                                </div>
                                <TapBlockPicker onInsert={appendSection} />
                            </>
                        )}
                        {pageSettings && (
                            <PageSettings
                                {...pageSettings}
                                hidden={tool !== 'Settings'}
                            />
                        )}
                    </section>
                    <ToolPanelResizer
                        width={toolsWidth}
                        onResize={setToolsWidth}
                    />
                </aside>

                <main
                    ref={canvas}
                    className="editor-canvas"
                    aria-label="Page canvas"
                    tabIndex={-1}
                >
                    <div
                        className="editor-artboard"
                        data-device={isMobile ? undefined : device}
                        data-empty={emptyDraft}
                    >
                        {emptyDraft && (
                            <div className="grid justify-items-center gap-3 border-b bg-background p-6 text-center">
                                <p className="font-medium">
                                    Start with your first block
                                </p>
                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={() => {
                                        setTool('Add');
                                        setSidebarHidden('tools', false);
                                        setPanel('tools');
                                        requestAnimationFrame(() =>
                                            toolHeading.current?.focus(),
                                        );
                                    }}
                                >
                                    <Plus aria-hidden="true" />
                                    Add blocks
                                </Button>
                            </div>
                        )}
                        <PreviewScreen.Provider value={previewScreen}>
                            <OpenBlockInspector.Provider
                                value={openBlockInspector}
                            >
                                <CanvasEditing.Provider
                                    value={{ openImage: openCanvasImage }}
                                >
                                    <Puck.Preview />
                                </CanvasEditing.Provider>
                            </OpenBlockInspector.Provider>
                        </PreviewScreen.Provider>
                    </div>
                </main>

                <aside
                    id="editor-side-panel"
                    className="editor-inspector"
                    aria-label={assisting ? 'Assistant' : 'Section inspector'}
                >
                    {assistant && (
                        <div className="editor-side-tabs">
                            <div role="group" aria-label="Sidebar">
                                <button
                                    type="button"
                                    aria-pressed={!assisting}
                                    onClick={() => showSideTab('edit')}
                                >
                                    <SlidersHorizontal
                                        size={15}
                                        aria-hidden="true"
                                    />
                                    Edit
                                </button>
                                <button
                                    type="button"
                                    aria-pressed={assisting}
                                    onClick={() => showSideTab('assistant')}
                                >
                                    <Sparkles size={15} aria-hidden="true" />
                                    Assistant
                                </button>
                            </div>
                        </div>
                    )}
                    {!assisting && (
                        <>
                            <div className="editor-panel-header editor-inspector-header">
                                <div>
                                    <p>Inspector</p>
                                    <h2 ref={inspectorHeading} tabIndex={-1}>
                                        {selection || 'Page content'}
                                    </h2>
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    className="editor-inspector-close"
                                    aria-label="Close inspector"
                                    onClick={closeSidePanel}
                                >
                                    <X aria-hidden="true" />
                                    Close
                                </Button>
                            </div>
                            <Puck.Fields />
                        </>
                    )}
                    {assistant && (
                        <AssistantPanel
                            page={assistant.page}
                            draft={assistant.draft}
                            active={assisting}
                            panel={panel}
                            onClose={closeSidePanel}
                            selectedBlock={
                                selectedItem
                                    ? {
                                          id: selectedItem.props.id,
                                          label: selection || 'page',
                                      }
                                    : null
                            }
                            onViewBlock={viewBlock}
                            onNavigate={onNavigate}
                        />
                    )}
                </aside>
            </div>
            {canvasImage && (
                <AssetPicker
                    label="Library image"
                    value={canvasImage.value}
                    onChange={saveCanvasImage}
                    canvasDialog={{
                        onClose: () => setCanvasImage(null),
                        trigger: canvasImage.trigger,
                    }}
                />
            )}
        </div>
    );
}

function PageNavigation({
    pages,
    onNavigate,
}: {
    pages: EditorPage[];
    onNavigate: () => boolean;
}) {
    const [query, setQuery] = useState('');
    const normalized = query.trim().toLowerCase();
    const visible = pages.filter(
        ({ title, slug }) =>
            title.toLowerCase().includes(normalized) ||
            slug.toLowerCase().includes(normalized),
    );

    return (
        <nav className="editor-pages" aria-label="Pages">
            <label className="editor-search">
                <Search size={14} aria-hidden />
                <input
                    type="search"
                    value={query}
                    placeholder="Find a page…"
                    aria-label="Find a page"
                    onChange={(event) => setQuery(event.target.value)}
                />
            </label>
            {visible.length === 0 ? (
                <p className="editor-placeholder">No matching pages.</p>
            ) : (
                <ul>
                    {visible.map(({ title, slug, href, current }) => (
                        <li key={href}>
                            <Link
                                href={href}
                                onBefore={onNavigate}
                                aria-current={current ? 'page' : undefined}
                            >
                                <FileText size={15} aria-hidden />
                                <span>
                                    <strong>{title}</strong>
                                    <small>/{slug}</small>
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </nav>
    );
}

<?php

namespace App\Filament\Pages;

use App\Filament\Support\ImageUpload;
use App\Support\PageContent;
use App\Support\PrivacyPolicy;
use App\Support\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\BaseFileUpload;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;
use UnitEnum;

/**
 * Editor for the copy and images of the home page and the fixed site pages.
 */
class SitePages extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Configuration';

    protected static ?string $navigationLabel = 'Pages';

    protected static ?string $title = 'Pages';

    protected static ?string $slug = 'pages';

    protected static ?int $navigationSort = 90;

    /** Longest side, in pixels, that uploaded page images are scaled down to. */
    private const MAX_IMAGE_DIMENSION = 2000;

    /** Largest header video, in kilobytes. The server's own PHP upload limit may be lower. */
    private const MAX_VIDEO_KILOBYTES = 10240;

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdministrator();
    }

    public function mount(): void
    {
        $this->form->fill(collect(PageContent::PAGES)
            ->mapWithKeys(fn (string $page): array => [$page => PageContent::raw($page)])
            ->put('privacy_policy', (string) Settings::get('privacy_policy'))
            ->all());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Pages')
                    ->persistTabInQueryString()
                    ->tabs([
                        Tab::make('Home')
                            ->icon(Heroicon::OutlinedHome)
                            ->schema($this->homeSchema()),
                        Tab::make('Services')
                            ->icon(Heroicon::OutlinedBriefcase)
                            ->schema($this->pageSchema('services')),
                        Tab::make('Approach')
                            ->icon(Heroicon::OutlinedMap)
                            ->schema($this->pageSchema('approach', steps: 'Approach steps')),
                        Tab::make('Booking')
                            ->icon(Heroicon::OutlinedCalendarDays)
                            ->schema($this->pageSchema('booking', steps: '"What happens next" steps')),
                        Tab::make('Contact')
                            ->icon(Heroicon::OutlinedPhone)
                            ->schema($this->pageSchema('contact')),
                        Tab::make('Privacy policy')
                            ->icon(Heroicon::OutlinedShieldCheck)
                            ->schema([
                                Section::make('Privacy policy')
                                    ->description('Content shown on the public /privacy page and in the mobile app. Leave empty to use the generated default policy.')
                                    ->schema([
                                        Textarea::make('privacy_policy')
                                            ->label('Policy content (Markdown or HTML)')
                                            ->placeholder(PrivacyPolicy::default())
                                            ->helperText('Use Markdown headings and lists, or paste a full HTML policy. Unsupported or unsafe HTML is removed when displayed.')
                                            ->rows(20)
                                            ->maxLength(50000),
                                    ]),
                            ]),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $state = $this->form->getState();

        foreach (PageContent::PAGES as $page) {
            PageContent::save($page, $state[$page] ?? []);
        }

        if (array_key_exists('privacy_policy', $state)) {
            $previousPolicy = (string) Settings::get('privacy_policy');
            $nextPolicy = trim((string) $state['privacy_policy']);
            if (trim($previousPolicy) !== $nextPolicy) {
                Settings::set('privacy_policy', $nextPolicy);
                Settings::set('privacy_policy_updated_at', now()->toDateString());
            }
        }

        PageContent::pruneUnusedMedia();

        Notification::make()
            ->success()
            ->title('Pages saved')
            ->send();
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getFormContentComponent(),
            ]);
    }

    protected function getFormContentComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->livewireSubmitHandler('save')
            ->footer([
                Actions::make([
                    Action::make('save')
                        ->label('Save pages')
                        ->submit('save')
                        ->keyBindings(['mod+s']),
                    Action::make('view')
                        ->label('View website')
                        ->color('gray')
                        ->url(route('home'), shouldOpenInNewTab: true),
                ])->key('form-actions'),
            ]);
    }

    /**
     * @return array<int, Component>
     */
    private function homeSchema(): array
    {
        return [
            Section::make('Hero')
                ->description('The first thing visitors see: heading, introduction, buttons and the panel beside them.')
                ->collapsible()
                ->schema([
                    TextInput::make('home.hero_eyebrow')
                        ->label('Small heading above the title')
                        ->placeholder('Defaults to the site tagline')
                        ->maxLength(255),
                    TextInput::make('home.hero_title')->label('Title')->required()->maxLength(255),
                    Textarea::make('home.hero_intro')->label('Introduction')->rows(4)->maxLength(2000),
                    $this->introLinesInput('home.hero_intro_lines'),
                    Grid::make(2)->schema([
                        TextInput::make('home.hero_primary_label')->label('Main button text')->helperText('Links to the services page.')->required()->maxLength(60),
                        TextInput::make('home.hero_secondary_label')->label('Second button text')->helperText('Links to the booking page.')->required()->maxLength(60),
                    ]),
                    Radio::make('home.hero_aside')
                        ->label('Beside the title, show')
                        ->options(PageContent::HERO_ASIDES)
                        ->default('card')
                        ->inline()
                        ->live(),
                    $this->imageUpload('home.hero_image', 'Hero image')
                        ->visible(fn (Get $get): bool => $get('home.hero_aside') === 'image'),
                    Radio::make('home.hero_image_position')
                        ->label('Image position')
                        ->options(PageContent::HERO_IMAGE_POSITIONS)
                        ->default('right')
                        ->inline()
                        ->visible(fn (Get $get): bool => $get('home.hero_aside') === 'image'),
                    $this->altText('home.hero_image_alt')
                        ->visible(fn (Get $get): bool => $get('home.hero_aside') === 'image'),
                    $this->videoUpload('home.hero_video', 'Background video (optional)'),
                    Section::make('Getting-started card')
                        ->visible(fn (Get $get): bool => $get('home.hero_aside') === 'card')
                        ->schema([
                            TextInput::make('home.card_eyebrow')->label('Small heading')->maxLength(255),
                            Textarea::make('home.card_text')->label('Text')->rows(2)->maxLength(500),
                            Repeater::make('home.card_steps')
                                ->label('Numbered steps')
                                ->schema([TextInput::make('text')->hiddenLabel()->required()->maxLength(255)])
                                ->addActionLabel('Add step')
                                ->reorderable()
                                ->maxItems(6),
                            TextInput::make('home.card_link_label')->label('Link text')->helperText('Links to the contact page.')->maxLength(60),
                        ]),
                ]),
            Section::make('Quick start')
                ->description('Round shortcuts under the hero that lead visitors to the right page. They follow what the site has switched on.')
                ->collapsible()
                ->schema([
                    Toggle::make('home.guide_enabled')->label('Show this section')->live(),
                    TextInput::make('home.guide_heading')->label('Heading')->required()->maxLength(255)
                        ->visible(fn (Get $get): bool => (bool) $get('home.guide_enabled')),
                ]),
            Section::make('Services')
                ->description('Featured services, taken from the Services list in the order set there.')
                ->collapsible()
                ->schema([
                    Toggle::make('home.services_enabled')->label('Show this section')->live(),
                    Grid::make(2)
                        ->visible(fn (Get $get): bool => (bool) $get('home.services_enabled'))
                        ->schema([
                            TextInput::make('home.services_eyebrow')->label('Small heading')->maxLength(255),
                            TextInput::make('home.services_heading')->label('Heading')->required()->maxLength(255),
                            TextInput::make('home.services_link_label')->label('Link text')->maxLength(60),
                            TextInput::make('home.services_count')->label('Number of services to show')->numeric()->integer()->minValue(1)->maxValue(12)->required(),
                        ]),
                ]),
            Section::make('Why work with me')
                ->collapsible()
                ->schema([
                    Toggle::make('home.why_enabled')->label('Show this section')->live(),
                    Grid::make(1)
                        ->visible(fn (Get $get): bool => (bool) $get('home.why_enabled'))
                        ->schema([
                            TextInput::make('home.why_eyebrow')->label('Small heading')->maxLength(255),
                            TextInput::make('home.why_heading')->label('Heading')->required()->maxLength(255),
                            Repeater::make('home.why_items')
                                ->label('Reasons')
                                ->schema([
                                    Grid::make(2)->schema([
                                        TextInput::make('heading')->label('Heading')->required()->maxLength(120),
                                        Select::make('icon')->label('Icon')->options(PageContent::ICONS)->default('fa-circle-check')->selectablePlaceholder(false),
                                    ]),
                                    Textarea::make('text')->label('Text')->rows(2)->maxLength(500),
                                    $this->imageUpload('image', 'Image (optional, shown instead of the icon)'),
                                ])
                                ->itemLabel(fn (array $state): ?string => $state['heading'] ?? null)
                                ->addActionLabel('Add reason')
                                ->collapsible()
                                ->reorderable()
                                ->maxItems(9),
                        ]),
                ]),
            Section::make('Recent work')
                ->description('Featured projects, taken from published Projects.')
                ->collapsible()
                ->schema([
                    Toggle::make('home.projects_enabled')->label('Show this section')->live(),
                    Grid::make(2)
                        ->visible(fn (Get $get): bool => (bool) $get('home.projects_enabled'))
                        ->schema([
                            TextInput::make('home.projects_eyebrow')->label('Small heading')->maxLength(255),
                            TextInput::make('home.projects_heading')->label('Heading')->required()->maxLength(255),
                            TextInput::make('home.projects_link_label')->label('Link text')->maxLength(60),
                            TextInput::make('home.projects_count')->label('Number of projects to show')->numeric()->integer()->minValue(1)->maxValue(12)->required(),
                        ]),
                ]),
            Section::make('Call to action')
                ->description('The closing banner with booking and contact buttons.')
                ->collapsible()
                ->schema([
                    Toggle::make('home.cta_enabled')->label('Show this section')->live(),
                    Grid::make(1)
                        ->visible(fn (Get $get): bool => (bool) $get('home.cta_enabled'))
                        ->schema([
                            TextInput::make('home.cta_title')->label('Heading')->required()->maxLength(255),
                            Textarea::make('home.cta_text')->label('Text')->rows(2)->maxLength(500),
                        ]),
                ]),
        ];
    }

    /**
     * @return array<int, Component>
     */
    private function introLinesInput(string $name): TextInput
    {
        return TextInput::make($name)
            ->label('Introduction lines shown before "Read more"')
            ->helperText('Longer introductions are shortened to this many lines with a "Read more" link. Use 0 to always show the full text.')
            ->numeric()
            ->integer()
            ->minValue(0)
            ->maxValue(10)
            ->default(PageContent::INTRO_LINES);
    }

    private function pageSchema(string $page, ?string $steps = null): array
    {
        $schema = [
            Section::make('Header')
                ->collapsible()
                ->schema([
                    TextInput::make("{$page}.eyebrow")->label('Small heading above the title')->maxLength(255),
                    TextInput::make("{$page}.title")->label('Title')->required()->maxLength(255),
                    Textarea::make("{$page}.intro")->label('Introduction')->rows(4)->maxLength(2000),
                    $this->introLinesInput("{$page}.intro_lines"),
                    $this->imageUpload("{$page}.image", 'Header image (optional)'),
                    $this->altText("{$page}.image_alt"),
                    $this->videoUpload("{$page}.video", 'Background video (optional)'),
                ]),
        ];

        if ($steps !== null) {
            $schema[] = Section::make($steps)
                ->collapsible()
                ->schema([
                    Repeater::make("{$page}.steps")
                        ->hiddenLabel()
                        ->schema([
                            TextInput::make('title')->label('Step title (optional)')->maxLength(120),
                            Textarea::make('text')->label('Text')->rows(2)->required()->maxLength(1000),
                            Grid::make(2)
                                ->visible($page === 'approach')
                                ->schema([
                                    TextInput::make('outcome')->label('You get (optional)')->placeholder('A clear summary of the problem')->helperText('What the client receives from this step.')->maxLength(160),
                                    Select::make('icon')->label('Icon')->options(PageContent::ICONS)->placeholder('None, show the step number'),
                                ]),
                            $this->imageUpload('image', 'Image (optional)'),
                        ])
                        ->itemLabel(fn (array $state): ?string => ($state['title'] ?? null) ?: str($state['text'] ?? '')->limit(60)->toString() ?: null)
                        ->addActionLabel('Add step')
                        ->collapsible()
                        ->reorderable()
                        ->maxItems(12),
                ]);
        }

        if ($page === 'approach') {
            array_push($schema, ...$this->approachSections());
        }

        $schema[] = Section::make('More content')
            ->description('Optional text and a picture gallery shown below the main page content.')
            ->collapsible()
            ->collapsed()
            ->schema([
                Textarea::make("{$page}.body")->label('Additional text')->rows(5)->maxLength(5000),
                Repeater::make("{$page}.gallery")
                    ->label('Gallery')
                    ->schema([
                        $this->imageUpload('image', 'Image')->required(),
                        TextInput::make('caption')->label('Caption (also used as alternative text)')->maxLength(255),
                    ])
                    ->grid(2)
                    ->addActionLabel('Add image')
                    ->reorderable()
                    ->maxItems(24),
            ]);

        return $schema;
    }

    /**
     * @return array<int, Component>
     */
    private function approachSections(): array
    {
        return [
            Section::make('How I work')
                ->description('Short promises shown below the steps.')
                ->collapsible()
                ->schema([
                    Toggle::make('approach.principles_enabled')->label('Show this section')->live(),
                    Grid::make(1)
                        ->visible(fn (Get $get): bool => (bool) $get('approach.principles_enabled'))
                        ->schema([
                            TextInput::make('approach.principles_heading')->label('Heading')->required()->maxLength(255),
                            Repeater::make('approach.principles')
                                ->hiddenLabel()
                                ->schema([
                                    Grid::make(2)->schema([
                                        TextInput::make('heading')->label('Heading')->required()->maxLength(120),
                                        Select::make('icon')->label('Icon')->options(PageContent::ICONS)->default('fa-circle-check')->selectablePlaceholder(false),
                                    ]),
                                    Textarea::make('text')->label('Text')->rows(2)->maxLength(500),
                                ])
                                ->itemLabel(fn (array $state): ?string => $state['heading'] ?? null)
                                ->addActionLabel('Add promise')
                                ->collapsible()
                                ->reorderable()
                                ->maxItems(4),
                        ]),
                ]),
            Section::make('Example and call to action')
                ->collapsible()
                ->schema([
                    Toggle::make('approach.project_enabled')->label('Show my latest published project as an example'),
                    TextInput::make('approach.cta_title')->label('Call to action title')->required()->maxLength(255),
                    Textarea::make('approach.cta_text')->label('Call to action text')->rows(2)->maxLength(500),
                ]),
        ];
    }

    private function imageUpload(string $name, string $label): FileUpload
    {
        return ImageUpload::make($name, PageContent::MEDIA_DIRECTORY, self::MAX_IMAGE_DIMENSION)
            ->label($label)
            ->helperText('PNG, JPG or WebP up to 10 MB. Large images are resized and compressed to WebP.')
            ->imageEditor()
            ->fetchFileInformation(false)
            ->getUploadedFileUsing(fn (BaseFileUpload $component, string $file): ?array => static::storedImage($component, $file));
    }

    private function videoUpload(string $name, string $label): FileUpload
    {
        $limit = static::maxVideoKilobytes();

        return FileUpload::make($name)
            ->label($label)
            ->helperText('Plays silently on repeat behind the text, instead of the image. MP4 (H.264) or WebM up to '.round($limit / 1024, 1).' MB; 5 to 15 seconds works best. If this page has an image, it shows until the video starts and for visitors who prefer less motion or data.')
            ->disk('public')
            ->directory(PageContent::MEDIA_DIRECTORY)
            ->visibility('public')
            ->acceptedFileTypes(['video/mp4', 'video/webm'])
            ->maxSize($limit)
            ->fetchFileInformation(false)
            ->getUploadedFileUsing(fn (BaseFileUpload $component, string $file): ?array => static::storedImage($component, $file))
            // Named from the checked file type, never from the name the browser sent.
            ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file): string => Str::ulid().($file->getMimeType() === 'video/webm' ? '.webm' : '.mp4'));
    }

    private static function maxVideoKilobytes(): int
    {
        return min(self::MAX_VIDEO_KILOBYTES, intdiv((int) UploadedFile::getMaxFilesize(), 1024));
    }

    private function altText(string $name): TextInput
    {
        return TextInput::make($name)
            ->label('Image description (alternative text)')
            ->helperText('Describe the image for people using screen readers. Leave blank if it is purely decorative.')
            ->maxLength(255);
    }

    /**
     * Preview saved images and videos through the public media route, so the admin works without a storage symlink.
     *
     * @return array{name: string, size: int, type: string, url: string}|null
     */
    private static function storedImage(BaseFileUpload $component, string $file): ?array
    {
        try {
            $disk = $component->getDisk();
            $url = PageContent::mediaUrl($file);

            if ($url === null) {
                return null;
            }

            return [
                'name' => basename($file),
                'size' => $disk->size($file),
                'type' => $disk->mimeType($file) ?: 'image/webp',
                'url' => $url,
            ];
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}

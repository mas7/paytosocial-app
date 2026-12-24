// PayToSocial design system — public surface. Tokens: src/styles/tokens.css. Gallery: /design-system.

// primitives
export { default as Badge } from './Badge';
export { default as Brand } from './Brand';
export { default as Button } from './Button';
export { default as Card } from './Card';
export { default as LegalDocument } from './LegalDocument';
export type { LegalSection } from './LegalDocument';
export { default as SiteFooter } from './SiteFooter';
export { default as SiteHeader } from './SiteHeader';
export { default as StatusChip } from './StatusChip';
export type { ChipStatus, PostStatus } from './StatusChip';

// forms
export { Checkbox, CodeBlock, CopyField, Dropdown, Field, Input, NumberInput, PasswordInput, RadioCards, Slider, TagInput, Textarea, Toggle } from './forms';
export type { DropdownGroup, DropdownItem, DropdownOption, DropdownTone, FieldProps, RadioCardOption } from './forms';

// overlays & navigation
export { Drawer, Menu, MenuList, Modal, Segmented, Tabs, ToastCard, ToastInline, ToastProvider, Tooltip, useToast } from './overlays';
export type { DialogProps, MenuItem, TabItem, ToastOptions, ToastTone } from './overlays';

// data display, feedback, identity
export {
  Accordion,
  AccountCard,
  Avatar,
  AvatarStack,
  CalendarChip as CalendarCellChip,
  DataTable,
  EmptyState,
  InlineAlert,
  InvoiceCard,
  KeyValueList,
  ListCard,
  MiniSelect,
  MoreChip,
  Pagination,
  PlatformIcon,
  ProgressRing,
  Skeleton,
  SkeletonCard,
  SetupChecklist,
  StatCard,
  Stepper,
  Timeline,
  WorkspaceTile,
} from './data';
export type { AccordionItem, AccountHealth, AvatarProps, AvatarSize, BulkAction, Column, Density, InvoiceLine, KeyValueRow, ListRow, RowMenuItem, SelectOption, SetupChecklistStep, TimelineItem, TimelineTone } from './data';

// pickers & upload (its listbox is exported as PickerDropdown; the full combobox is forms' Dropdown)
export {
  DatePicker,
  dateKey,
  Dropdown as PickerDropdown,
  Dropzone,
  FileRow,
  QuickTimes,
  TIME_SLOTS,
  TIMEZONES,
  TimeSelect,
  TimezoneSelect,
  tzOffsetLabel,
} from './pickers';
export type { DropdownOption as PickerDropdownOption, DropzoneState, FileStatus, QuickTime } from './pickers';

// charts & health
export { BarChart, ChartSkeleton, Donut, HealthStrip, Heatmap, LineChart, PlatformMark, RateBars, Sparkline, StatTile, ease, spring, useChartClock } from './charts';
export type { DonutPart, HeatCell, HealthItem, HealthStatus, RateRow } from './charts';

// calendar
export { Calendar, CalendarChip, PostCard, addDays, byTime, chipVars, fmtDay, fmtWhen, sameDay, startOfWeek } from './calendar';
export type { CalendarPost, CalendarView } from './calendar';

// composer
export {
  AiPanel,
  Composer,
  DEFAULT_SETTINGS,
  FacebookPreview,
  fromTikTokSettings,
  InstagramPreview,
  LinkedInPreview,
  MediaGrid,
  PLATFORM_LIMITS,
  PinterestPreview,
  PlatformSettings,
  PublishProgress,
  RichText,
  SchedulePanel,
  SnapchatPreview,
  ThreadsPreview,
  TikTokPreview,
  XPreview,
  YouTubePreview,
  relTime,
  toTikTokSettings,
} from './composer';
export type {
  ComposerProps,
  ComposerAccount,
  ComposerAi,
  ComposerAiContext,
  ComposerChannelOptions,
  ComposerMedia,
  ComposerOption,
  ComposerOptionName,
  ComposerOptionState,
  ComposerOptionsLoader,
  ComposerPayload,
  ComposerSettings,
  ComposerTarget,
  ComposerTemplate,
  PreviewAccount,
  PreviewProps,
  PublishStage,
  PublishProgressStage,
  TikTokPostSettingsData,
  TikTokPrivacyLevel,
} from './composer';

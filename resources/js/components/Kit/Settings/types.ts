// The wire shape of a setting blocker or suggestion (Tey\Kit\Features\Settings\Setup\SettingFix; docs/settings-blockers.md).
export type SettingFixAction = {
    label: string;
    url: string;
    method: string;
    intent?: string | null;
};
export type SettingFixItem = {
    key: string;
    detail: string;
    state: string;
    level: 'blocker' | 'suggestion';
    dismissible: boolean;
    fix: SettingFixAction | null;
    link: SettingFixAction | null;
    who: string | null;
    dismiss?: SettingFixAction | null;
};

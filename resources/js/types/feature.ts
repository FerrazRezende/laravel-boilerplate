export type RolloutStrategy = 'inactive' | 'percentage' | 'users' | 'all';

export type FeatureHistoryAction = 'activated' | 'deactivated' | 'updated';

export interface Feature {
    name: string;
    display_name: string;
    description: string;
    is_active: boolean;
    strategy: RolloutStrategy;
    strategy_label: string;
    percentage: number;
    user_ids?: string[];
}

export interface FeatureCollection {
    data: Feature[];
}

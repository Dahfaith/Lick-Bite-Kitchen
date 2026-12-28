export type BrandBranchSummary = {
    id: number;
    name: string;
    slug: string;
    city: string;
};

export type BrandContext = {
    code: 'lick_and_bite' | 'pitch_and_thread';
    name: string;
    tagline: string;
    theme: 'kitchen' | 'jersey';
    mainUrl: string;
    jerseyUrl: string;
    branches: BrandBranchSummary[];
    paymentMethods: {
        paystack: boolean;
        payOnDelivery: boolean;
        payOnPickup: boolean;
    };
};

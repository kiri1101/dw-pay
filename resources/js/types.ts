export type PaymentStatus = 'PENDING' | 'COMPLETED' | 'FAILED';

export type PaymentRow = {
    reference: string;
    amount: string;
    description: string | null;
    receiverPhone: string | null;
    receiverName: string | null;
    status: PaymentStatus;
    failureCode: string | null;
    createdAt: string;
};

export type PaymentDetail = PaymentRow & {
    idempotencyKey: string;
    processedAt: string | null;
    balanceBefore: string | null;
    balanceAfter: string | null;
};

export type SharedProps = {
    auth: { user: { name: string; email: string } | null };
    flash: { error: string | null };
};

export type LoginProps = Record<string, never>;

export type DashboardProps = {
    balance: string;
    stats: { completed: number; failed: number };
    payments: {
        data: PaymentRow[];
        currentPage: number;
        lastPage: number;
        total: number;
        from: number | null;
        to: number | null;
    };
};

export type PaymentShowProps = { payment: PaymentDetail };

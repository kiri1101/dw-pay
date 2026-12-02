import type { PaymentStatus } from '../types';

export const statusLabel: Record<PaymentStatus, string> = {
    PENDING: 'En attente',
    COMPLETED: 'Effectué',
    FAILED: 'Échoué',
};

export const statusClass: Record<PaymentStatus, string> = {
    PENDING: 'wait',
    COMPLETED: 'ok',
    FAILED: 'ko',
};

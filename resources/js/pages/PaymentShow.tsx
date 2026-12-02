import { Head, Link, useForm } from '@inertiajs/react';
import { Button } from 'primereact/button';
import { Tag } from 'primereact/tag';
import type { FormEvent } from 'react';

import AppLayout from '../layouts/AppLayout';
import { formatDateTime } from '../lib/date';
import { formatFcfa } from '../lib/money';
import { statusClass, statusLabel } from '../lib/status';
import type { PaymentShowProps } from '../types';

function explanation(status: string, failureCode: string | null): { title: string; text: string } | null {
    if (status === 'PENDING') {
        return {
            title: 'Paiement en attente.',
            text: "Le paiement n'est pas encore traité. Aucun montant n'a été débité. Rejouez la demande pour terminer le traitement.",
        };
    }

    if (status === 'FAILED' && failureCode === 'INSUFFICIENT_FUNDS') {
        return {
            title: 'Le solde est insuffisant.',
            text: "Aucun montant n'a été débité. Saisissez un montant plus petit dans un nouveau paiement.",
        };
    }

    if (status === 'FAILED' && failureCode === 'PROCESSING_ERROR') {
        return {
            title: 'Une erreur est survenue pendant le traitement.',
            text: "Aucun montant n'a été débité. Faites un nouveau paiement.",
        };
    }

    return null;
}

export default function PaymentShow({ payment }: PaymentShowProps) {
    const form = useForm({
        receiver_phone: payment.receiverPhone ?? '',
        receiver_name: payment.receiverName ?? '',
        amount: payment.amount,
        description: payment.description ?? '',
        idempotency_key: payment.idempotencyKey,
    });

    function replay(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post('/payments');
    }

    const failed = payment.status === 'FAILED';
    const note = explanation(payment.status, payment.failureCode);
    const showBalances = payment.balanceBefore !== null && payment.balanceAfter !== null;
    const errors = Object.values(form.errors);

    return (
        <AppLayout>
            <Head title={`Paiement ${payment.reference}`} />
            <div className="wrap">
                <p className="back">
                    <Link href="/">Retour au tableau de bord</Link>
                </p>
            </div>
            <article className="slip">
                <div className={failed ? 'head bad' : 'head'}>
                    <Tag value={statusLabel[payment.status]} className={`tag ${statusClass[payment.status]}`} />
                    <p className="big">{formatFcfa(payment.amount)}</p>
                </div>
                <div className="body">
                    {note && (
                        <div className="note-box">
                            <b>{note.title}</b>
                            <p className="hint">{note.text}</p>
                        </div>
                    )}
                    {showBalances && payment.balanceBefore !== null && payment.balanceAfter !== null && (
                        <div>
                            <div className="ln">
                                <span>Solde avant</span>
                                <span>{formatFcfa(payment.balanceBefore)}</span>
                            </div>
                            <div className="ln">
                                <span>Paiement</span>
                                <span>{`− ${formatFcfa(payment.amount)}`}</span>
                            </div>
                            <div className="ln tot">
                                <span>Solde après</span>
                                <span>{formatFcfa(payment.balanceAfter)}</span>
                            </div>
                        </div>
                    )}
                    <dl>
                        <dt>Référence</dt>
                        <dd>{payment.reference}</dd>
                        <dt>Bénéficiaire</dt>
                        <dd>{payment.receiverName ?? 'Non renseigné'}</dd>
                        <dt>Téléphone du bénéficiaire</dt>
                        <dd>{payment.receiverPhone ?? 'Non renseigné'}</dd>
                        <dt>Description</dt>
                        <dd>{payment.description ?? 'Sans description'}</dd>
                        <dt>Créé le</dt>
                        <dd>{formatDateTime(payment.createdAt)}</dd>
                        {payment.processedAt !== null && (
                            <>
                                <dt>Traité le</dt>
                                <dd>{formatDateTime(payment.processedAt)}</dd>
                            </>
                        )}
                    </dl>
                    <form onSubmit={replay}>
                        {errors.length > 0 && (
                            <div role="alert" className="error block">
                                {errors.map((message) => (
                                    <p key={message}>{message}</p>
                                ))}
                            </div>
                        )}
                        <Button
                            type="submit"
                            label="Rejouer la demande"
                            className="btn out"
                            disabled={form.processing}
                        />
                        <p className="hint">Une demande déjà traitée n'est jamais débitée une seconde fois.</p>
                    </form>
                </div>
            </article>
        </AppLayout>
    );
}

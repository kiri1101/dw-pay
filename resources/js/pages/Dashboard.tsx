import { Head, Link, useForm } from '@inertiajs/react';
import { Button } from 'primereact/button';
import { Column } from 'primereact/column';
import { DataTable } from 'primereact/datatable';
import { InputText } from 'primereact/inputtext';
import { Tag } from 'primereact/tag';
import { useState } from 'react';
import type { FormEvent } from 'react';

import Icon from '../components/Icon';
import AppLayout from '../layouts/AppLayout';
import { formatDate } from '../lib/date';
import { formatFcfa } from '../lib/money';
import { statusClass, statusLabel } from '../lib/status';
import { uuid } from '../lib/uuid';
import type { DashboardProps, PaymentRow } from '../types';

function shorten(reference: string): string {
    return reference.length > 14 ? `${reference.slice(0, 14)}…` : reference;
}

function pageNumbers(current: number, last: number): number[] {
    return [...new Set([1, current - 1, current, current + 1, last])]
        .filter((page) => page >= 1 && page <= last)
        .sort((a, b) => a - b);
}

export default function Dashboard({ balance, stats, payments }: DashboardProps) {
    const [initialKey] = useState(uuid);
    const form = useForm({
        receiver_phone: '',
        receiver_name: '',
        amount: '',
        description: '',
        idempotency_key: initialKey,
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post('/payments', {
            onSuccess: () => {
                form.reset('receiver_phone', 'receiver_name', 'amount', 'description');
                form.setData('idempotency_key', uuid());
            },
            onError: (errors) => {
                if (errors.idempotency_key) {
                    form.setData('idempotency_key', uuid());
                }
            },
        });
    }

    const { data, currentPage, lastPage, total, from, to } = payments;

    return (
        <AppLayout>
            <Head title="Tableau de bord" />
            <section className="card stats" aria-label="Résumé du compte">
                <div className="stat">
                    <span className="ico">
                        <Icon name="wallet" />
                    </span>
                    <p>
                        <span>Solde disponible</span>
                        <b>{formatFcfa(balance)}</b>
                    </p>
                </div>
                <div className="stat">
                    <span className="ico">
                        <Icon name="check" />
                    </span>
                    <p>
                        <span>Paiements effectués</span>
                        <b>{stats.completed}</b>
                    </p>
                </div>
                <div className="stat">
                    <span className="ico bad">
                        <Icon name="cross" />
                    </span>
                    <p>
                        <span>Paiements échoués</span>
                        <b>{stats.failed}</b>
                    </p>
                </div>
            </section>
            <form className="card pay" id="nouveau-paiement" onSubmit={submit} noValidate>
                <h2>Nouveau paiement</h2>
                <div className="grid">
                    <div className="field">
                        <label htmlFor="receiver_phone">Numéro de téléphone du bénéficiaire</label>
                        <InputText
                            id="receiver_phone"
                            name="receiver_phone"
                            type="number"
                            min="0"
                            step="1"
                            onWheel={(event) => event.currentTarget.blur()}
                            inputMode="numeric"
                            autoComplete="off"
                            className="field-input"
                            value={form.data.receiver_phone}
                            onChange={(event) => form.setData('receiver_phone', event.target.value)}
                            aria-invalid={form.errors.receiver_phone ? true : undefined}
                            aria-describedby={form.errors.receiver_phone ? 'receiver_phone-error' : undefined}
                        />
                        {form.errors.receiver_phone && (
                            <p id="receiver_phone-error" className="error">
                                {form.errors.receiver_phone}
                            </p>
                        )}
                    </div>
                    <div className="field">
                        <label htmlFor="receiver_name">Nom complet du bénéficiaire</label>
                        <InputText
                            id="receiver_name"
                            name="receiver_name"
                            type="text"
                            maxLength={120}
                            autoComplete="off"
                            className="field-input"
                            value={form.data.receiver_name}
                            onChange={(event) => form.setData('receiver_name', event.target.value)}
                            aria-invalid={form.errors.receiver_name ? true : undefined}
                            aria-describedby={form.errors.receiver_name ? 'receiver_name-error' : undefined}
                        />
                        {form.errors.receiver_name && (
                            <p id="receiver_name-error" className="error">
                                {form.errors.receiver_name}
                            </p>
                        )}
                    </div>
                    <div className="field">
                        <label htmlFor="amount">Montant à envoyer (FCFA)</label>
                        <InputText
                            id="amount"
                            name="amount"
                            type="number"
                            min="0"
                            step="any"
                            onWheel={(event) => event.currentTarget.blur()}
                            inputMode="decimal"
                            autoComplete="off"
                            className="field-input money"
                            value={form.data.amount}
                            onChange={(event) => form.setData('amount', event.target.value)}
                            aria-invalid={form.errors.amount ? true : undefined}
                            aria-describedby={form.errors.amount ? 'amount-error' : 'amount-hint'}
                        />
                        {form.errors.amount ? (
                            <p id="amount-error" className="error">
                                {form.errors.amount}
                            </p>
                        ) : (
                            <p id="amount-hint" className="hint">
                                Jusqu'à 4 décimales, par exemple 19,4425.
                            </p>
                        )}
                    </div>
                    <div className="field">
                        <label htmlFor="description">Description (facultatif)</label>
                        <InputText
                            id="description"
                            name="description"
                            type="text"
                            maxLength={140}
                            autoComplete="off"
                            className="field-input"
                            value={form.data.description}
                            onChange={(event) => form.setData('description', event.target.value)}
                            aria-invalid={form.errors.description ? true : undefined}
                            aria-describedby={form.errors.description ? 'description-error' : undefined}
                        />
                        {form.errors.description && (
                            <p id="description-error" className="error">
                                {form.errors.description}
                            </p>
                        )}
                    </div>
                </div>
                {form.errors.idempotency_key && (
                    <p role="alert" className="error block">
                        {form.errors.idempotency_key}
                    </p>
                )}
                <Button type="submit" label="Payer" className="btn" disabled={form.processing} />
            </form>
            <section className="card hist" id="historique" aria-labelledby="history-title">
                <h2 id="history-title">Historique des paiements</h2>
                <div className="list scroll" role="region" aria-label="Tableau de l'historique" tabIndex={0}>
                    <DataTable
                        value={data}
                        dataKey="reference"
                        tableStyle={{ minWidth: '800px' }}
                        emptyMessage="Aucun paiement pour le moment. Faites votre premier paiement avec le formulaire ci-dessus."
                    >
                        <Column
                            header="Bénéficiaire"
                            body={(row: PaymentRow) => (
                                <span className="two">
                                    <b title={row.receiverName ?? undefined}>{row.receiverName ?? 'Non renseigné'}</b>
                                    <span>{row.receiverPhone}</span>
                                </span>
                            )}
                        />
                        <Column
                            header="Référence"
                            body={(row: PaymentRow) => (
                                <span className="two">
                                    <span title={row.reference}>{shorten(row.reference)}</span>
                                    <span>{formatDate(row.createdAt)}</span>
                                </span>
                            )}
                        />
                        <Column
                            header="Description"
                            body={(row: PaymentRow) => (
                                <span className="clip" title={row.description ?? undefined}>
                                    {row.description ?? 'Sans description'}
                                </span>
                            )}
                        />
                        <Column
                            header="Montant"
                            headerClassName="amt"
                            bodyClassName="amt"
                            body={(row: PaymentRow) => formatFcfa(row.amount)}
                        />
                        <Column
                            header="Statut"
                            body={(row: PaymentRow) => (
                                <Tag value={statusLabel[row.status]} className={`tag ${statusClass[row.status]}`} />
                            )}
                        />
                        <Column
                            header="Action"
                            body={(row: PaymentRow) => (
                                <Link
                                    className="act"
                                    href={`/payments/${row.reference}`}
                                    aria-label={`Voir le paiement ${row.reference}`}
                                >
                                    Voir
                                </Link>
                            )}
                        />
                    </DataTable>
                </div>
                {total > 0 && (
                    <div className="foot">
                        <p className="m">
                            Paiements {from} à {to} sur {total}
                        </p>
                        {lastPage > 1 && (
                            <nav className="pager" aria-label="Pagination de l'historique">
                                {pageNumbers(currentPage, lastPage).map((page, index, pages) => (
                                    <span key={page}>
                                        {index > 0 && page - pages[index - 1]! > 1 && <span className="gap">…</span>}
                                        <Link
                                            href={`/?page=${page}`}
                                            className={page === currentPage ? 'pg on' : 'pg'}
                                            aria-current={page === currentPage ? 'page' : undefined}
                                            aria-label={`Page ${page}`}
                                        >
                                            {page}
                                        </Link>
                                    </span>
                                ))}
                            </nav>
                        )}
                    </div>
                )}
            </section>
        </AppLayout>
    );
}

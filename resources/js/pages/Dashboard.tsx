import { Head, Link, useForm } from '@inertiajs/react';
import { Button } from 'primereact/button';
import { Column } from 'primereact/column';
import { DataTable } from 'primereact/datatable';
import { InputText } from 'primereact/inputtext';
import { Tag } from 'primereact/tag';
import { useState } from 'react';
import type { FormEvent } from 'react';

import AppLayout from '../layouts/AppLayout';
import { formatDate } from '../lib/date';
import { formatFcfa } from '../lib/money';
import { statusClass, statusLabel } from '../lib/status';
import { uuid } from '../lib/uuid';
import type { DashboardProps, PaymentRow } from '../types';

function shorten(reference: string): string {
    return reference.length > 14 ? `${reference.slice(0, 14)}…` : reference;
}

export default function Dashboard({ balance, payments }: DashboardProps) {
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

    const hero = (
        <div className="hero">
            <div>
                <h2>Solde disponible</h2>
                <p className="bal">
                    {formatFcfa(balance).replace(/ FCFA$/, '')} <small>FCFA</small>
                </p>
            </div>
            <form className="pay" onSubmit={submit} noValidate>
                <h2>Nouveau paiement</h2>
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
                {form.errors.idempotency_key && (
                    <p role="alert" className="error block">
                        {form.errors.idempotency_key}
                    </p>
                )}
                <Button type="submit" label="Payer" className="btn wide" disabled={form.processing} />
            </form>
        </div>
    );

    const { data, currentPage, lastPage } = payments;

    return (
        <AppLayout tone="dark" hero={hero}>
            <Head title="Tableau de bord" />
            <section className="wrap hist" aria-labelledby="history-title">
                <h2 id="history-title">Historique des paiements</h2>
                <div className="list scroll" role="region" aria-label="Tableau de l'historique" tabIndex={0}>
                    <DataTable
                        value={data}
                        dataKey="reference"
                        tableStyle={{ minWidth: '980px' }}
                        emptyMessage="Aucun paiement pour le moment. Faites votre premier paiement avec le formulaire ci-dessus."
                    >
                        <Column header="Date" body={(row: PaymentRow) => formatDate(row.createdAt)} />
                        <Column
                            header="Référence"
                            body={(row: PaymentRow) => <span title={row.reference}>{shorten(row.reference)}</span>}
                        />
                        <Column header="Bénéficiaire" body={(row: PaymentRow) => row.receiverName ?? 'Non renseigné'} />
                        <Column header="Description" body={(row: PaymentRow) => row.description ?? 'Sans description'} />
                        <Column
                            header="Statut"
                            body={(row: PaymentRow) => (
                                <Tag value={statusLabel[row.status]} className={`tag ${statusClass[row.status]}`} />
                            )}
                        />
                        <Column
                            header="Montant"
                            headerClassName="amt"
                            bodyClassName="amt"
                            body={(row: PaymentRow) => formatFcfa(row.amount)}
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
                {lastPage > 1 && (
                    <nav className="pager" aria-label="Pagination de l'historique">
                        {currentPage > 1 ? (
                            <Link className="act" href={`/?page=${currentPage - 1}`}>
                                Précédent
                            </Link>
                        ) : (
                            <span className="act off" aria-disabled="true">
                                Précédent
                            </span>
                        )}
                        <span className="m">
                            Page {currentPage} sur {lastPage}
                        </span>
                        {currentPage < lastPage ? (
                            <Link className="act" href={`/?page=${currentPage + 1}`}>
                                Suivant
                            </Link>
                        ) : (
                            <span className="act off" aria-disabled="true">
                                Suivant
                            </span>
                        )}
                    </nav>
                )}
            </section>
        </AppLayout>
    );
}

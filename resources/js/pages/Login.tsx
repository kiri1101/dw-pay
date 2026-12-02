import { Head, useForm } from '@inertiajs/react';
import { Button } from 'primereact/button';
import { InputText } from 'primereact/inputtext';
import type { FormEvent } from 'react';

import type { LoginProps } from '../types';

export default function Login(_props: LoginProps) {
    const form = useForm({ email: '', password: '' });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post('/login', { onFinish: () => form.reset('password') });
    }

    return (
        <div className="login">
            <Head title="Connexion" />
            <div className="brand">
                <span className="logo">Mini paiement</span>
                <p>Payez une fois, débité une fois.</p>
                <span>Comptes de démonstration en FCFA</span>
            </div>
            <main className="enter">
                <form onSubmit={submit} noValidate>
                    <h1>Se connecter</h1>
                    <div className="field">
                        <label htmlFor="email">Adresse e-mail</label>
                        <InputText
                            id="email"
                            type="email"
                            name="email"
                            autoComplete="username"
                            className="field-input"
                            value={form.data.email}
                            onChange={(event) => form.setData('email', event.target.value)}
                            aria-invalid={form.errors.email ? true : undefined}
                            aria-describedby={form.errors.email ? 'email-error' : undefined}
                        />
                        {form.errors.email && (
                            <p id="email-error" className="error">
                                {form.errors.email}
                            </p>
                        )}
                    </div>
                    <div className="field">
                        <label htmlFor="password">Mot de passe</label>
                        <InputText
                            id="password"
                            type="password"
                            name="password"
                            autoComplete="current-password"
                            className="field-input"
                            value={form.data.password}
                            onChange={(event) => form.setData('password', event.target.value)}
                            aria-invalid={form.errors.password ? true : undefined}
                            aria-describedby={form.errors.password ? 'password-error' : undefined}
                        />
                        {form.errors.password && (
                            <p id="password-error" className="error">
                                {form.errors.password}
                            </p>
                        )}
                    </div>
                    <Button
                        type="submit"
                        label="Se connecter"
                        className="btn wide"
                        disabled={form.processing}
                    />
                </form>
            </main>
        </div>
    );
}

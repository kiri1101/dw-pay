import { Link, router, usePage } from '@inertiajs/react';
import { Button } from 'primereact/button';
import { InputText } from 'primereact/inputtext';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';

import Icon from '../components/Icon';
import type { SharedProps } from '../types';

function initials(name: string): string {
    return name
        .split(' ')
        .slice(0, 2)
        .map((part) => part.charAt(0))
        .join('');
}

export default function AppLayout({ children }: { children: ReactNode }) {
    const { props, url } = usePage<SharedProps>();
    const { auth, flash } = props;
    const [reference, setReference] = useState('');
    const [loggingOut, setLoggingOut] = useState(false);
    const onDashboard = !url.startsWith('/payments');

    function search(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get('/payments/search', { reference });
    }

    function logout() {
        router.post('/logout', {}, {
            onStart: () => setLoggingOut(true),
            onFinish: () => setLoggingOut(false),
        });
    }

    return (
        <div className="shell">
            <aside className="side">
                <a className="logo" href="/">
                    Mini paiement
                </a>
                <nav className="menu" aria-label="Navigation principale">
                    <Link href="/" className={onDashboard ? 'on' : undefined} aria-current={onDashboard ? 'page' : undefined}>
                        <Icon name="home" />
                        Tableau de bord
                    </Link>
                    <a href="/#nouveau-paiement">
                        <Icon name="send" />
                        Nouveau paiement
                    </a>
                    <a href="/#historique">
                        <Icon name="list" />
                        Historique
                    </a>
                </nav>
                {auth.user && (
                    <div className="me">
                        <span className="avatar" aria-hidden="true">
                            {initials(auth.user.name)}
                        </span>
                        <span className="id">
                            <b>{auth.user.name}</b>
                            <span>{auth.user.email}</span>
                        </span>
                        <Button
                            type="button"
                            label="Se déconnecter"
                            className="btn out"
                            onClick={logout}
                            disabled={loggingOut}
                        />
                    </div>
                )}
            </aside>
            <main className="main">
                <header className="masthead">
                    {auth.user && <h1>Bonjour {auth.user.name.split(' ')[0]},</h1>}
                    <form className="find" method="get" action="/payments/search" onSubmit={search} role="search">
                        <InputText
                            className="field-input"
                            name="reference"
                            aria-label="Référence du paiement"
                            placeholder="Référence PAY-…"
                            value={reference}
                            onChange={(event) => setReference(event.target.value)}
                        />
                        <Button type="submit" label="Rechercher" className="btn out" />
                    </form>
                </header>
                {flash.error && (
                    <p role="alert" className="flash">
                        {flash.error}
                    </p>
                )}
                {children}
            </main>
        </div>
    );
}

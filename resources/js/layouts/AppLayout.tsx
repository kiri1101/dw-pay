import { router, usePage } from '@inertiajs/react';
import { Button } from 'primereact/button';
import { InputText } from 'primereact/inputtext';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';

import type { SharedProps } from '../types';

type Props = {
    tone?: 'dark' | 'light';
    hero?: ReactNode;
    children: ReactNode;
};

export default function AppLayout({ tone = 'light', hero, children }: Props) {
    const { auth, flash } = usePage<SharedProps>().props;
    const [reference, setReference] = useState('');
    const [loggingOut, setLoggingOut] = useState(false);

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
        <div className={tone === 'dark' ? 'shell' : 'shell sand'}>
            <header className={tone === 'dark' ? 'top' : 'plain'}>
                <div className="wrap">
                    <nav className="bar">
                        <a className="logo" href="/">
                            Mini paiement
                        </a>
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
                        {auth.user && <span className="who">{auth.user.name}</span>}
                        <Button
                            type="button"
                            label="Se déconnecter"
                            className="btn out"
                            onClick={logout}
                            disabled={loggingOut}
                        />
                    </nav>
                    {flash.error && (
                        <p role="alert" className="flash">
                            {flash.error}
                        </p>
                    )}
                    {hero}
                </div>
            </header>
            <main>{children}</main>
        </div>
    );
}

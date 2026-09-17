import { useEffect, useState } from 'react';
import Sidebar from '@/Components/Sidebar';
import { Bars3Icon, BellIcon, CheckCircleIcon, ExclamationCircleIcon, XMarkIcon } from '@heroicons/react/24/outline';
import { router, usePage } from '@inertiajs/react';

export default function AppLayout({ header, children }) {
    const [sidebarOpen, setSidebarOpen] = useState(false);
    const { props } = usePage();
    const flash = props.flash;
    const [notification, setNotification] = useState(null);
    const [notificationsOpen, setNotificationsOpen] = useState(false);
    const notifications = props.notifications ?? { unread_count: 0, items: [] };

    useEffect(() => {
        const nextNotification = flash?.success
            ? { type: 'success', message: flash.success }
            : flash?.error
                ? { type: 'error', message: flash.error }
                : null;

        setNotification(nextNotification);

        if (!nextNotification) return undefined;

        const timeout = window.setTimeout(() => setNotification(null), 5000);

        return () => window.clearTimeout(timeout);
    }, [flash?.success, flash?.error]);

    return (
        <div className="min-h-screen bg-[linear-gradient(180deg,#f7faf8_0%,#f4f8f6_100%)] text-dark-900">
            <Sidebar sidebarOpen={sidebarOpen} setSidebarOpen={setSidebarOpen} />

            <div className="lg:pl-72">
                <header className="sticky top-0 z-30 flex min-h-20 shrink-0 items-center gap-4 border-b border-emerald-100 bg-white/85 px-4 shadow-sm backdrop-blur-md sm:px-6">
                    <button
                        onClick={() => setSidebarOpen(true)}
                        className="rounded-xl p-2 text-dark-500 hover:bg-emerald-50 hover:text-emerald-700 lg:hidden"
                    >
                        <Bars3Icon className="h-6 w-6" />
                    </button>

                    {header && <div className="flex-1">{header}</div>}
                    <div className="relative">
                        <button
                            type="button"
                            onClick={() => setNotificationsOpen((open) => !open)}
                            className="relative rounded-xl border border-slate-200 bg-white p-2.5 text-slate-600 shadow-sm hover:bg-emerald-50 hover:text-emerald-700"
                            aria-label="Afficher les notifications"
                        >
                            <BellIcon className="h-6 w-6" />
                            {notifications.unread_count > 0 && <span className="absolute -right-1 -top-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-bold text-white">{notifications.unread_count}</span>}
                        </button>
                        {notificationsOpen && (
                            <div className="absolute right-0 top-14 z-50 w-[min(24rem,calc(100vw-2rem))] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl">
                                <div className="flex items-center justify-between border-b border-slate-100 px-4 py-3">
                                    <h2 className="font-bold text-slate-900">Notifications</h2>
                                    <span className="text-xs font-semibold text-slate-500">{notifications.unread_count} non lue(s)</span>
                                </div>
                                <div className="max-h-96 overflow-y-auto">
                                    {notifications.items.length ? notifications.items.map((item) => (
                                        <button type="button" key={item.id} onClick={() => router.post(route('notifications.read', item.id))} className={`block w-full border-b border-slate-100 px-4 py-3 text-left last:border-0 hover:bg-slate-50 ${item.read_at ? '' : 'bg-emerald-50/60'}`}>
                                            <p className="text-sm font-bold text-slate-900">{item.title}</p>
                                            <p className="mt-1 text-xs leading-5 text-slate-600">{item.message}</p>
                                            {!item.read_at && <span className="mt-2 inline-block text-[11px] font-semibold text-emerald-700">Cliquer pour lire</span>}
                                        </button>
                                    )) : <p className="px-4 py-8 text-center text-sm text-slate-500">Aucune notification.</p>}
                                </div>
                            </div>
                        )}
                    </div>
                </header>

                {notification && (
                    <div
                        role="status"
                        aria-live="polite"
                        className={`fixed right-4 top-24 z-40 flex max-w-md items-start gap-3 rounded-2xl border px-4 py-3 text-sm font-medium shadow-lg sm:right-6 ${
                            notification.type === 'success'
                                ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                                : 'border-red-200 bg-red-50 text-red-800'
                        }`}
                    >
                        {notification.type === 'success'
                            ? <CheckCircleIcon className="h-5 w-5 shrink-0" />
                            : <ExclamationCircleIcon className="h-5 w-5 shrink-0" />}
                        <span className="leading-5">{notification.message}</span>
                        <button
                            type="button"
                            onClick={() => setNotification(null)}
                            className="ml-2 shrink-0 rounded-lg p-0.5 opacity-60 transition hover:bg-black/5 hover:opacity-100"
                            aria-label="Fermer la notification"
                        >
                            <XMarkIcon className="h-4 w-4" />
                        </button>
                    </div>
                )}

                <main className="p-4 sm:p-6">{children}</main>
            </div>
        </div>
    );
}

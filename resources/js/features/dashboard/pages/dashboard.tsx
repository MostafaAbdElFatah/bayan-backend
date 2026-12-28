import { Head } from '@inertiajs/react';
import { PlaceholderPattern } from '@/shared/components/ui/placeholder-pattern';
import { dashboard } from '@/routes';

const METRIC_PLACEHOLDER_SLOTS = [1, 2, 3] as const;

export default function Dashboard() {
    return (
        <>
            <Head title="Dashboard" />
            <div className="dashboard-overview">
                <div className="dashboard-overview__metrics">
                    {METRIC_PLACEHOLDER_SLOTS.map((slot) => (
                        <div
                            key={slot}
                            className="dashboard-placeholder-slot dashboard-placeholder-slot--metric"
                        >
                            <PlaceholderPattern className="dashboard-placeholder-pattern" />
                        </div>
                    ))}
                </div>
                <div className="dashboard-placeholder-slot dashboard-placeholder-slot--main">
                    <PlaceholderPattern className="dashboard-placeholder-pattern" />
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};

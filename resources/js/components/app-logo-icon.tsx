import { UtensilsCrossed } from 'lucide-react';
import type { LucideProps } from 'lucide-react';

/** The QResto mark: the same crossed cutlery as staff sign-in and the favicon. */
export default function AppLogoIcon(props: LucideProps) {
    return <UtensilsCrossed aria-hidden="true" {...props} />;
}

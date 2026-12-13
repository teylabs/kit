import {
    DropdownMenuContent as HostDropdownMenuContent,
    DropdownMenuSubContent as HostDropdownMenuSubContent,
} from '@/components/ui/dropdown-menu';
import { SheetContent as HostSheetContent } from '@/components/ui/sheet';
import { stillWhenReduced } from './reducedMotion';

// The host's menu and sheet panels as the `@kit/ui` barrel exports them: still under prefers-reduced-motion (reducedMotion.ts), with no slide or zoom as they
// open and close.
export const DropdownMenuContent = stillWhenReduced(HostDropdownMenuContent);
export const DropdownMenuSubContent = stillWhenReduced(
    HostDropdownMenuSubContent,
);
export const SheetContent = stillWhenReduced(HostSheetContent);

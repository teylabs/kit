import {
    DropdownMenuContent as HostDropdownMenuContent,
    DropdownMenuSubContent as HostDropdownMenuSubContent,
} from '@/components/ui/dropdown-menu';
import { SheetContent as HostSheetContent } from '@/components/ui/sheet';
import { stillWhenReduced } from './reducedMotion';

// The host's menu and sheet panels as the `@kit/ui` barrel exports them: still under prefers-reduced-motion (reducedMotion.ts), with no slide or zoom as they
// open and close. The menu panels keep 8px from every edge of the screen (`collisionPadding`, as the kit's own menus do) unless the caller sets their own.
export const DropdownMenuContent = stillWhenReduced(HostDropdownMenuContent, {
    collisionPadding: 8,
});
export const DropdownMenuSubContent = stillWhenReduced(
    HostDropdownMenuSubContent,
    { collisionPadding: 8 },
);
export const SheetContent = stillWhenReduced(HostSheetContent);

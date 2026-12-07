import { usePage } from '@inertiajs/vue3';
import { sound } from '@/sound';

/** The sound player with the shop's defaults from the page (Admin → Settings → Sound). */
export function useSound() {
    const page = usePage();
    sound.setShop(page.props.app?.sound ?? {});
    sound.listen();
    return sound;
}

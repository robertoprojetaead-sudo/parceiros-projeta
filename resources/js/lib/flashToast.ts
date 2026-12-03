import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { complete } from '@/actions/App/Http/Controllers/SchoolClassController';
import type { FlashClassReadyToComplete, FlashToast } from '@/types/ui';

export function initializeFlashToast(): void {
    router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash;

        const toastData = flash?.toast as FlashToast | undefined;

        if (toastData) {
            toast[toastData.type](toastData.message);
        }

        const readyToComplete = flash?.classReadyToComplete as
            FlashClassReadyToComplete | undefined;

        if (readyToComplete) {
            toast.info(
                `Turma "${readyToComplete.name}" está pronta para ser encerrada.`,
                {
                    description:
                        'Todos os certificados desta turma já foram emitidos.',
                    duration: 15000,
                    action: {
                        label: 'Encerrar turma',
                        onClick: () =>
                            router.post(complete(readyToComplete.id).url),
                    },
                },
            );
        }
    });
}

import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { complete } from '@/actions/App/Http/Controllers/SchoolClassController';
import type { FlashClassReadyToComplete, FlashToast } from '@/types/ui';

export function initializeFlashToast(): void {
    router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash;

        const toastData = flash?.toast as FlashToast | undefined;

        if (toastData) {
            // Erros (ex.: 401/400 do Asaas) trazem a causa e o que fazer:
            // ficam mais tempo na tela e com botão de fechar para dar tempo
            // de ler.
            toast[toastData.type](
                toastData.message,
                toastData.type === 'error'
                    ? { duration: 15000, closeButton: true }
                    : undefined,
            );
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

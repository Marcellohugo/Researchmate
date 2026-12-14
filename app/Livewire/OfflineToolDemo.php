<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Services\AI\OfflineToolRouter;
use Illuminate\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Uji normalisasi DOI')]
class OfflineToolDemo extends Component
{
    public string $prompt = 'Normalisasi DOI https://doi.org/10.3389/FRAI.2025.1571527';

    /** @var array{tool: string, arguments: array{doi: string}, result: array{doi: string|null}}|null */
    #[Locked]
    public ?array $execution = null;

    public function run(OfflineToolRouter $router): void
    {
        $this->resetValidation();
        $this->execution = null;

        try {
            $this->execution = $router->run($this->prompt);
        } catch (InvalidArgumentException $exception) {
            $this->addError('prompt', $exception->getMessage());
        }
    }

    public function restoreExample(): void
    {
        $this->reset('prompt', 'execution');
        $this->resetValidation();
    }

    public function render(): View
    {
        return view('livewire.offline-tool-demo');
    }
}

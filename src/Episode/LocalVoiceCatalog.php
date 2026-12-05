<?php

declare(strict_types=1);

namespace App\Episode;

use Symfony\AI\Platform\Bridge\Ollama\TextToSpeech;
use Symfony\AI\Platform\Capability;
use Symfony\AI\Platform\ModelCatalog\AbstractModelCatalog;

/**
 * The catalog of the local voice platform (config/packages/ai.yaml): whatever its name, the model
 * of LOCAL_VOICE_MODEL is a speech model. The catalog of the Ollama bridge would ask Ollama what
 * the model can do, and the servers that only have the "POST /v1/audio/speech" of OpenAI cannot tell.
 * To drop for the generic bridge once it speaks (symfony/ai#3058).
 */
final class LocalVoiceCatalog extends AbstractModelCatalog
{
    public function __construct()
    {
        $this->models = [];
    }

    public function getModel(string $modelName): TextToSpeech
    {
        return new TextToSpeech($modelName, [Capability::INPUT_TEXT, Capability::OUTPUT_AUDIO, Capability::TEXT_TO_SPEECH]);
    }
}

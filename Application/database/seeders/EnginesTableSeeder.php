<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EnginesTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $engines = [
            [
                'id' => 1,
                'name' => 'DALLE 2',
                'alias' => 'dall-e-2',
                'logo' => 'images/engines/openai-dalle-2.png',
                'handler' => 'App\\Engines\\OpenAIDalle2Engine',
                'credentials' => '{"api_key":"sdfadsfds"}',
                'instructions' => '<p>
    You can get your API key from: <a href="https://platform.openai.com/api-keys" target="_blank">https://platform.openai.com/api-keys</a>
</p>
<p>
    <strong>Allowed Sizes</strong>
</p>
<ul>
    <li>256x256</li>
    <li>512x512</li>
    <li>1024x1024</li>
</ul>',
                'filters' => 'porn,sex,sexy',
                'support_negative_prompt' => 0,
                'sizes' => '256x256,512x512,1024x1024',
                'art_styles' => '3d model, Analog film, Anime, Cinematic, Comic book, Digital art, Enhance, Fantasy art, Isometric, Line art, Low poly, Modeling compound, Neon punk, Origami, Photographic, Pixel art, Tile texture',
                'lightning_styles' => 'Ambient, Backlight, Blue Hour, Cinematic, Cold, Dramatic, Foggy, Golden Hour, Hard, Natural, Neon, Studio, Warm',
                'moods' => 'Aggressive, Angry, Boring, Bright, Calm, Cheerful, Chilling, Colorful, Dark, Neutral',
                'max' => 10,
                'status' => 1,
                'created_at' => '2024-03-23 17:21:38',
                'updated_at' => '2026-01-12 04:30:55',
            ],
            [
                'id' => 2,
                'name' => 'DALLE 3',
                'alias' => 'dall-e-3',
                'logo' => 'images/engines/openai-dalle-3.png',
                'handler' => 'App\\Engines\\OpenAIDalle3Engine',
                'credentials' => '{"api_key":null}',
                'instructions' => '<p>
    You can get your API key from: <a href="https://platform.openai.com/api-keys" target="_blank">https://platform.openai.com/api-keys</a>
</p>
<p>
    <strong>Allowed Sizes</strong>
</p>
<ul>
    <li>1024x1024</li>
    <li>1792x1024</li>
    <li>1024x1792</li>
</ul>',
                'filters' => 'porn,sex,sexy',
                'support_negative_prompt' => 0,
                'sizes' => '1024x1024,1792x1024,1024x1792',
                'art_styles' => '3d model, Analog film, Anime, Cinematic, Comic book, Digital art, Enhance, Fantasy art, Isometric, Line art, Low poly, Modeling compound, Neon punk, Origami, Photographic, Pixel art, Tile texture',
                'lightning_styles' => 'Ambient, Backlight, Blue Hour, Cinematic, Cold, Dramatic, Foggy, Golden Hour, Hard, Natural, Neon, Studio, Warm',
                'moods' => 'Aggressive, Angry, Boring, Bright, Calm, Cheerful, Chilling, Colorful, Dark, Neutral',
                'max' => 1,
                'status' => 0,
                'created_at' => '2024-03-23 17:24:17',
                'updated_at' => '2024-11-04 11:04:41',
            ],
            [
                'id' => 3,
                'name' => 'FLUX Dev',
                'alias' => 'flux-dev',
                'logo' => 'images/engines/replicate.png',
                'handler' => 'App\\Engines\\ReplicateFluxEngine',
                'credentials' => '{"api_token":null}',
                'instructions' => '<p>
    You can get your API token from: <a href="https://replicate.com/account/api-tokens" target="_blank">https://replicate.com/account/api-tokens</a>
</p>
<p>
    <strong>Allowed Sizes</strong>
</p>
<ul>
    <li>1:1</li>
    <li>2:3</li>
    <li>3:2</li>
    <li>4:5</li>
    <li>5:4</li>
    <li>4:3</li>
    <li>3:4</li>
    <li>16:9</li>
    <li>21:9</li>
    <li>9:16</li>
    <li>9:21</li>
</ul>

',
                'filters' => 'porn,sex,sexy',
                'support_negative_prompt' => 0,
                'sizes' => '1:1,2:3,3:2,4:5,5:4,4:3,3:4,16:9,21:9,9:16,9:21',
                'art_styles' => '3d model, Analog film, Anime, Cinematic, Comic book, Digital art, Enhance, Fantasy art, Isometric, Line art, Low poly, Modeling compound, Neon punk, Origami, Photographic, Pixel art, Tile texture',
                'lightning_styles' => 'Ambient, Backlight, Blue Hour, Cinematic, Cold, Dramatic, Foggy, Golden Hour, Hard, Natural, Neon, Studio, Warm',
                'moods' => 'Aggressive, Angry, Boring, Bright, Calm, Cheerful, Chilling, Colorful, Dark, Neutral',
                'max' => 4,
                'status' => 0,
                'created_at' => '2024-03-23 17:35:53',
                'updated_at' => '2024-11-04 11:43:12',
            ],
            [
                'id' => 4,
                'name' => 'FLUX Pro',
                'alias' => 'flux-pro',
                'logo' => 'images/engines/replicate.png',
                'handler' => 'App\\Engines\\ReplicateFluxEngine',
                'credentials' => '{"api_token":null}',
                'instructions' => '<p>
    You can get your API token from: <a href="https://replicate.com/account/api-tokens" target="_blank">https://replicate.com/account/api-tokens</a>
</p>
<p>
    <strong>Allowed Sizes</strong>
</p>
<ul>
    <li>1:1</li>
    <li>2:3</li>
    <li>3:2</li>
    <li>4:5</li>
    <li>5:4</li>
    <li>4:3</li>
    <li>3:4</li>
    <li>16:9</li>
    <li>21:9</li>
    <li>9:16</li>
    <li>9:21</li>
</ul>

',
                'filters' => 'porn,sex,sexy',
                'support_negative_prompt' => 0,
                'sizes' => '1:1,2:3,3:2,4:5,5:4,4:3,3:4,16:9,21:9,9:16,9:21',
                'art_styles' => '3d model, Analog film, Anime, Cinematic, Comic book, Digital art, Enhance, Fantasy art, Isometric, Line art, Low poly, Modeling compound, Neon punk, Origami, Photographic, Pixel art, Tile texture',
                'lightning_styles' => 'Ambient, Backlight, Blue Hour, Cinematic, Cold, Dramatic, Foggy, Golden Hour, Hard, Natural, Neon, Studio, Warm',
                'moods' => 'Aggressive, Angry, Boring, Bright, Calm, Cheerful, Chilling, Colorful, Dark, Neutral',
                'max' => 1,
                'status' => 0,
                'created_at' => '2024-03-23 17:35:53',
                'updated_at' => '2024-11-04 11:04:54',
            ],
            [
                'id' => 5,
                'name' => 'FLUX 1.1 Pro',
                'alias' => 'flux-1.1-pro',
                'logo' => 'images/engines/replicate.png',
                'handler' => 'App\\Engines\\ReplicateFluxEngine',
                'credentials' => '{"api_token":null}',
                'instructions' => '<p>
    You can get your API token from: <a href="https://replicate.com/account/api-tokens" target="_blank">https://replicate.com/account/api-tokens</a>
</p>
<p>
    <strong>Allowed Sizes</strong>
</p>
<ul>
    <li>1:1</li>
    <li>2:3</li>
    <li>3:2</li>
    <li>4:5</li>
    <li>5:4</li>
    <li>4:3</li>
    <li>3:4</li>
    <li>16:9</li>
    <li>21:9</li>
    <li>9:16</li>
    <li>9:21</li>
</ul>

',
                'filters' => 'porn,sex,sexy',
                'support_negative_prompt' => 0,
                'sizes' => '1:1,2:3,3:2,4:5,5:4,4:3,3:4,16:9,21:9,9:16,9:21',
                'art_styles' => '3d model, Analog film, Anime, Cinematic, Comic book, Digital art, Enhance, Fantasy art, Isometric, Line art, Low poly, Modeling compound, Neon punk, Origami, Photographic, Pixel art, Tile texture',
                'lightning_styles' => 'Ambient, Backlight, Blue Hour, Cinematic, Cold, Dramatic, Foggy, Golden Hour, Hard, Natural, Neon, Studio, Warm',
                'moods' => 'Aggressive, Angry, Boring, Bright, Calm, Cheerful, Chilling, Colorful, Dark, Neutral',
                'max' => 1,
                'status' => 0,
                'created_at' => '2024-03-23 17:35:53',
                'updated_at' => '2024-11-04 11:04:59',
            ],
            [
                'id' => 6,
                'name' => 'FLUX Schnell',
                'alias' => 'flux-schnell',
                'logo' => 'images/engines/replicate.png',
                'handler' => 'App\\Engines\\ReplicateFluxEngine',
                'credentials' => '{"api_token":null}',
                'instructions' => '<p>
    You can get your API token from: <a href="https://replicate.com/account/api-tokens" target="_blank">https://replicate.com/account/api-tokens</a>
</p>
<p>
    <strong>Allowed Sizes</strong>
</p>
<ul>
    <li>1:1</li>
    <li>2:3</li>
    <li>3:2</li>
    <li>4:5</li>
    <li>5:4</li>
    <li>4:3</li>
    <li>3:4</li>
    <li>16:9</li>
    <li>21:9</li>
    <li>9:16</li>
    <li>9:21</li>
</ul>

',
                'filters' => 'porn,sex,sexy',
                'support_negative_prompt' => 0,
                'sizes' => '1:1,2:3,3:2,4:5,5:4,4:3,3:4,16:9,21:9,9:16,9:21',
                'art_styles' => '3d model, Analog film, Anime, Cinematic, Comic book, Digital art, Enhance, Fantasy art, Isometric, Line art, Low poly, Modeling compound, Neon punk, Origami, Photographic, Pixel art, Tile texture',
                'lightning_styles' => 'Ambient, Backlight, Blue Hour, Cinematic, Cold, Dramatic, Foggy, Golden Hour, Hard, Natural, Neon, Studio, Warm',
                'moods' => 'Aggressive, Angry, Boring, Bright, Calm, Cheerful, Chilling, Colorful, Dark, Neutral',
                'max' => 4,
                'status' => 0,
                'created_at' => '2024-03-23 17:35:53',
                'updated_at' => '2024-11-04 11:05:05',
            ],
            [
                'id' => 7,
                'name' => 'Stable Diffusion Xl v1.0',
                'alias' => 'stable-diffusion-xl-1024-v1-0',
                'logo' => 'images/engines/stability-ai.png',
                'handler' => 'App\\Engines\\StabilityAiEngine',
                'credentials' => '{"api_key":null}',
                'instructions' => '<p>
    You can get your API key from: <a href="https://platform.stability.ai/account/keys" target="_blank">https://platform.stability.ai/account/keys</a>
</p>
<p>
    <strong>Allowed Sizes</strong>
</p>
<ul>
    <li>1024x1024</li>
    <li>1152x896</li>
    <li>896x1152</li>
    <li>1216x832</li>
    <li>1344x768</li>
    <li>768x1344</li>
    <li>1536x640</li>
    <li>640x1536</li>
</ul>',
                'filters' => 'porn,sex,sexy',
                'support_negative_prompt' => 1,
                'sizes' => '1024x1024,1152x896,896x1152,1216x832,1344x768,768x1344,1536x640,640x1536',
                'art_styles' => '3d model, Analog film, Anime, Cinematic, Comic book, Digital art, Enhance, Fantasy art, Isometric, Line art, Low poly, Modeling compound, Neon punk, Origami, Photographic, Pixel art, Tile texture',
                'lightning_styles' => 'Ambient, Backlight, Blue Hour, Cinematic, Cold, Dramatic, Foggy, Golden Hour, Hard, Natural, Neon, Studio, Warm',
                'moods' => 'Aggressive, Angry, Boring, Bright, Calm, Cheerful, Chilling, Colorful, Dark, Neutral',
                'max' => 10,
                'status' => 0,
                'created_at' => '2024-03-23 17:28:35',
                'updated_at' => '2024-11-04 11:05:12',
            ],
            [
                'id' => 8,
                'name' => 'Stable Diffusion v1.6',
                'alias' => 'stable-diffusion-v1-6',
                'logo' => 'images/engines/stability-ai.png',
                'handler' => 'App\\Engines\\StabilityAiEngine',
                'credentials' => '{"api_key":null}',
                'instructions' => '<p>
    You can get your API key from: <a href="https://platform.stability.ai/account/keys" target="_blank">https://platform.stability.ai/account/keys</a>
</p>
<p>
    <strong>Allowed Sizes</strong>
</p>
<ul>
    <li>1024x1024</li>
    <li>1152x896</li>
    <li>896x1152</li>
    <li>1216x832</li>
    <li>1344x768</li>
    <li>768x1344</li>
    <li>1536x640</li>
    <li>640x1536</li>
</ul>',
                'filters' => 'porn,sex,sexy',
                'support_negative_prompt' => 1,
                'sizes' => '1024x1024,1152x896,896x1152,1216x832,1344x768,768x1344,1536x640,640x1536',
                'art_styles' => '3d model, Analog film, Anime, Cinematic, Comic book, Digital art, Enhance, Fantasy art, Isometric, Line art, Low poly, Modeling compound, Neon punk, Origami, Photographic, Pixel art, Tile texture',
                'lightning_styles' => 'Ambient, Backlight, Blue Hour, Cinematic, Cold, Dramatic, Foggy, Golden Hour, Hard, Natural, Neon, Studio, Warm',
                'moods' => 'Aggressive, Angry, Boring, Bright, Calm, Cheerful, Chilling, Colorful, Dark, Neutral',
                'max' => 10,
                'status' => 0,
                'created_at' => '2024-03-23 17:28:35',
                'updated_at' => '2024-11-04 11:05:17',
            ],
            [
                'id' => 9,
                'name' => 'Stable Diffusion Image Ultra',
                'alias' => 'stable-image-ultra',
                'logo' => 'images/engines/stability-ai.png',
                'handler' => 'App\\Engines\\StableImageUltraEngine',
                'credentials' => '{"api_key":null}',
                'instructions' => '<p>
    You can get your API key from: <a href="https://platform.stability.ai/account/keys" target="_blank">https://platform.stability.ai/account/keys</a>
</p>
<p>
    <strong>Allowed Sizes</strong>
</p>
<ul>
    <li>1:1</li>
    <li>2:3</li>
    <li>3:2</li>
    <li>4:5</li>
    <li>5:4</li>
    <li>16:9</li>
    <li>21:9</li>
    <li>9:16</li>
    <li>9:21</li>
</ul>
',
                'filters' => 'porn,sex,sexy',
                'support_negative_prompt' => 1,
                'sizes' => '1:1,2:3,3:2,4:5,5:4,16:9,21:9,9:16,9:21',
                'art_styles' => '3d model, Analog film, Anime, Cinematic, Comic book, Digital art, Enhance, Fantasy art, Isometric, Line art, Low poly, Modeling compound, Neon punk, Origami, Photographic, Pixel art, Tile texture',
                'lightning_styles' => 'Ambient, Backlight, Blue Hour, Cinematic, Cold, Dramatic, Foggy, Golden Hour, Hard, Natural, Neon, Studio, Warm',
                'moods' => 'Aggressive, Angry, Boring, Bright, Calm, Cheerful, Chilling, Colorful, Dark, Neutral',
                'max' => 1,
                'status' => 0,
                'created_at' => '2024-03-23 17:28:35',
                'updated_at' => '2024-11-04 11:43:18',
            ],
            [
                'id' => 10,
                'name' => 'Stable Diffusion Image Core',
                'alias' => 'stable-image-core',
                'logo' => 'images/engines/stability-ai.png',
                'handler' => 'App\\Engines\\StableImageCoreEngine',
                'credentials' => '{"api_key":null}',
                'instructions' => '<p>
    You can get your API key from: <a href="https://platform.stability.ai/account/keys" target="_blank">https://platform.stability.ai/account/keys</a>
</p>
<p>
    <strong>Allowed Sizes</strong>
</p>
<ul>
    <li>1:1</li>
    <li>2:3</li>
    <li>3:2</li>
    <li>4:5</li>
    <li>5:4</li>
    <li>16:9</li>
    <li>21:9</li>
    <li>9:16</li>
    <li>9:21</li>
</ul>
',
                'filters' => 'porn,sex,sexy',
                'support_negative_prompt' => 1,
                'sizes' => '1:1,2:3,3:2,4:5,5:4,16:9,21:9,9:16,9:21',
                'art_styles' => '3d model, Analog film, Anime, Cinematic, Comic book, Digital art, Enhance, Fantasy art, Isometric, Line art, Low poly, Modeling compound, Neon punk, Origami, Photographic, Pixel art, Tile texture',
                'lightning_styles' => 'Ambient, Backlight, Blue Hour, Cinematic, Cold, Dramatic, Foggy, Golden Hour, Hard, Natural, Neon, Studio, Warm',
                'moods' => 'Aggressive, Angry, Boring, Bright, Calm, Cheerful, Chilling, Colorful, Dark, Neutral',
                'max' => 1,
                'status' => 0,
                'created_at' => '2024-03-23 17:28:35',
                'updated_at' => '2024-11-04 11:05:29',
            ],
            [
                'id' => 11,
                'name' => 'Stable Diffusion 3 Medium',
                'alias' => 'sd3-medium',
                'logo' => 'images/engines/stability-ai.png',
                'handler' => 'App\\Engines\\StableImageSD3Engine',
                'credentials' => '{"api_key":null}',
                'instructions' => '<p>
    You can get your API key from: <a href="https://platform.stability.ai/account/keys" target="_blank">https://platform.stability.ai/account/keys</a>
</p>
<p>
    <strong>Allowed Sizes</strong>
</p>
<ul>
    <li>1:1</li>
    <li>2:3</li>
    <li>3:2</li>
    <li>4:5</li>
    <li>5:4</li>
    <li>16:9</li>
    <li>21:9</li>
    <li>9:16</li>
    <li>9:21</li>
</ul>
',
                'filters' => 'porn,sex,sexy',
                'support_negative_prompt' => 1,
                'sizes' => '1:1,2:3,3:2,4:5,5:4,16:9,21:9,9:16,9:21',
                'art_styles' => '3d model, Analog film, Anime, Cinematic, Comic book, Digital art, Enhance, Fantasy art, Isometric, Line art, Low poly, Modeling compound, Neon punk, Origami, Photographic, Pixel art, Tile texture',
                'lightning_styles' => 'Ambient, Backlight, Blue Hour, Cinematic, Cold, Dramatic, Foggy, Golden Hour, Hard, Natural, Neon, Studio, Warm',
                'moods' => 'Aggressive, Angry, Boring, Bright, Calm, Cheerful, Chilling, Colorful, Dark, Neutral',
                'max' => 1,
                'status' => 0,
                'created_at' => '2024-03-23 17:28:35',
                'updated_at' => '2024-11-04 11:05:35',
            ],
            [
                'id' => 12,
                'name' => 'Stable Diffusion 3 Large',
                'alias' => 'sd3-large',
                'logo' => 'images/engines/stability-ai.png',
                'handler' => 'App\\Engines\\StableImageSD3Engine',
                'credentials' => '{"api_key":null}',
                'instructions' => '<p>
    You can get your API key from: <a href="https://platform.stability.ai/account/keys" target="_blank">https://platform.stability.ai/account/keys</a>
</p>
<p>
    <strong>Allowed Sizes</strong>
</p>
<ul>
    <li>1:1</li>
    <li>2:3</li>
    <li>3:2</li>
    <li>4:5</li>
    <li>5:4</li>
    <li>16:9</li>
    <li>21:9</li>
    <li>9:16</li>
    <li>9:21</li>
</ul>
',
                'filters' => 'porn,sex,sexy',
                'support_negative_prompt' => 1,
                'sizes' => '1:1,2:3,3:2,4:5,5:4,16:9,21:9,9:16,9:21',
                'art_styles' => '3d model, Analog film, Anime, Cinematic, Comic book, Digital art, Enhance, Fantasy art, Isometric, Line art, Low poly, Modeling compound, Neon punk, Origami, Photographic, Pixel art, Tile texture',
                'lightning_styles' => 'Ambient, Backlight, Blue Hour, Cinematic, Cold, Dramatic, Foggy, Golden Hour, Hard, Natural, Neon, Studio, Warm',
                'moods' => 'Aggressive, Angry, Boring, Bright, Calm, Cheerful, Chilling, Colorful, Dark, Neutral',
                'max' => 1,
                'status' => 0,
                'created_at' => '2024-03-23 17:28:35',
                'updated_at' => '2024-11-04 11:05:40',
            ],
            [
                'id' => 13,
                'name' => 'Stable Diffusion 3 Large Turbo',
                'alias' => 'sd3-large-turbo',
                'logo' => 'images/engines/stability-ai.png',
                'handler' => 'App\\Engines\\StableImageSD3Engine',
                'credentials' => '{"api_key":null}',
                'instructions' => '<p>
    You can get your API key from: <a href="https://platform.stability.ai/account/keys" target="_blank">https://platform.stability.ai/account/keys</a>
</p>
<p>
    <strong>Allowed Sizes</strong>
</p>
<ul>
    <li>1:1</li>
    <li>2:3</li>
    <li>3:2</li>
    <li>4:5</li>
    <li>5:4</li>
    <li>16:9</li>
    <li>21:9</li>
    <li>9:16</li>
    <li>9:21</li>
</ul>
',
                'filters' => 'porn,sex,sexy',
                'support_negative_prompt' => 1,
                'sizes' => '1:1,2:3,3:2,4:5,5:4,16:9,21:9,9:16,9:21',
                'art_styles' => '3d model, Analog film, Anime, Cinematic, Comic book, Digital art, Enhance, Fantasy art, Isometric, Line art, Low poly, Modeling compound, Neon punk, Origami, Photographic, Pixel art, Tile texture',
                'lightning_styles' => 'Ambient, Backlight, Blue Hour, Cinematic, Cold, Dramatic, Foggy, Golden Hour, Hard, Natural, Neon, Studio, Warm',
                'moods' => 'Aggressive, Angry, Boring, Bright, Calm, Cheerful, Chilling, Colorful, Dark, Neutral',
                'max' => 1,
                'status' => 0,
                'created_at' => '2024-03-23 17:28:35',
                'updated_at' => '2024-11-04 11:05:46',
            ],
            [
                'id' => 14,
                'name' => 'Stable Diffusion 3.0 Medium',
                'alias' => 'sd3.5-medium',
                'logo' => 'images/engines/stability-ai.png',
                'handler' => 'App\\Engines\\StableImageSD3Engine',
                'credentials' => '{"api_key":null}',
                'instructions' => '<p>
    You can get your API key from: <a href="https://platform.stability.ai/account/keys" target="_blank">https://platform.stability.ai/account/keys</a>
</p>
<p>
    <strong>Allowed Sizes</strong>
</p>
<ul>
    <li>1:1</li>
    <li>2:3</li>
    <li>3:2</li>
    <li>4:5</li>
    <li>5:4</li>
    <li>16:9</li>
    <li>21:9</li>
    <li>9:16</li>
    <li>9:21</li>
</ul>
',
                'filters' => 'porn,sex,sexy',
                'support_negative_prompt' => 1,
                'sizes' => '1:1,2:3,3:2,4:5,5:4,16:9,21:9,9:16,9:21',
                'art_styles' => '3d model, Analog film, Anime, Cinematic, Comic book, Digital art, Enhance, Fantasy art, Isometric, Line art, Low poly, Modeling compound, Neon punk, Origami, Photographic, Pixel art, Tile texture',
                'lightning_styles' => 'Ambient, Backlight, Blue Hour, Cinematic, Cold, Dramatic, Foggy, Golden Hour, Hard, Natural, Neon, Studio, Warm',
                'moods' => 'Aggressive, Angry, Boring, Bright, Calm, Cheerful, Chilling, Colorful, Dark, Neutral',
                'max' => 1,
                'status' => 0,
                'created_at' => '2024-03-23 17:28:35',
                'updated_at' => '2024-11-04 11:05:51',
            ],
            [
                'id' => 15,
                'name' => 'Stable Diffusion 3.5 Large',
                'alias' => 'sd3.5-large',
                'logo' => 'images/engines/stability-ai.png',
                'handler' => 'App\\Engines\\StableImageSD3Engine',
                'credentials' => '{"api_key":null}',
                'instructions' => '<p>
    You can get your API key from: <a href="https://platform.stability.ai/account/keys" target="_blank">https://platform.stability.ai/account/keys</a>
</p>
<p>
    <strong>Allowed Sizes</strong>
</p>
<ul>
    <li>1:1</li>
    <li>2:3</li>
    <li>3:2</li>
    <li>4:5</li>
    <li>5:4</li>
    <li>16:9</li>
    <li>21:9</li>
    <li>9:16</li>
    <li>9:21</li>
</ul>
',
                'filters' => 'porn,sex,sexy',
                'support_negative_prompt' => 1,
                'sizes' => '1:1,2:3,3:2,4:5,5:4,16:9,21:9,9:16,9:21',
                'art_styles' => '3d model, Analog film, Anime, Cinematic, Comic book, Digital art, Enhance, Fantasy art, Isometric, Line art, Low poly, Modeling compound, Neon punk, Origami, Photographic, Pixel art, Tile texture',
                'lightning_styles' => 'Ambient, Backlight, Blue Hour, Cinematic, Cold, Dramatic, Foggy, Golden Hour, Hard, Natural, Neon, Studio, Warm',
                'moods' => 'Aggressive, Angry, Boring, Bright, Calm, Cheerful, Chilling, Colorful, Dark, Neutral',
                'max' => 1,
                'status' => 0,
                'created_at' => '2024-03-23 17:28:35',
                'updated_at' => '2024-11-04 11:05:57',
            ],
            [
                'id' => 16,
                'name' => 'Stable Diffusion 3.5 Large Turbo',
                'alias' => 'sd3.5-large-turbo',
                'logo' => 'images/engines/stability-ai.png',
                'handler' => 'App\\Engines\\StableImageSD3Engine',
                'credentials' => '{"api_key":null}',
                'instructions' => '<p>
    You can get your API key from: <a href="https://platform.stability.ai/account/keys" target="_blank">https://platform.stability.ai/account/keys</a>
</p>
<p>
    <strong>Allowed Sizes</strong>
</p>
<ul>
    <li>1:1</li>
    <li>2:3</li>
    <li>3:2</li>
    <li>4:5</li>
    <li>5:4</li>
    <li>16:9</li>
    <li>21:9</li>
    <li>9:16</li>
    <li>9:21</li>
</ul>
',
                'filters' => 'porn,sex,sexy',
                'support_negative_prompt' => 1,
                'sizes' => '1:1,2:3,3:2,4:5,5:4,16:9,21:9,9:16,9:21',
                'art_styles' => '3d model, Analog film, Anime, Cinematic, Comic book, Digital art, Enhance, Fantasy art, Isometric, Line art, Low poly, Modeling compound, Neon punk, Origami, Photographic, Pixel art, Tile texture',
                'lightning_styles' => 'Ambient, Backlight, Blue Hour, Cinematic, Cold, Dramatic, Foggy, Golden Hour, Hard, Natural, Neon, Studio, Warm',
                'moods' => 'Aggressive, Angry, Boring, Bright, Calm, Cheerful, Chilling, Colorful, Dark, Neutral',
                'max' => 1,
                'status' => 0,
                'created_at' => '2024-03-23 17:28:35',
                'updated_at' => '2024-11-04 11:06:02',
            ],
            [
                'id' => 17,
                'name' => 'Modelslab Stable Diffusion',
                'alias' => 'stable-diffusion-api',
                'logo' => 'images/engines/stable-diffusion-api.png',
                'handler' => 'App\\Engines\\ModelsLabSDEngine',
                'credentials' => '{"api_key":null}',
                'instructions' => '<p>
    You can get your API key from: <a href="https://modelslab.com/dashboard/api-keys" target="_blank">https://modelslab.com/dashboard/api-keys</a>
</p>
<p>
    <strong>Allowed Sizes</strong>
</p>
<ul>
    <li>512x512</li>
    <li>1024x1024</li>
    <li>1920x1080</li>
    <li>1800x1200</li>
    <li>1200x1800</li>
    <li>1080x1350</li>
    <li>1280x1024</li>
    <li>1080x1440</li>
    <li>1024x768</li>
    <li>1080x1920</li>
    <li>1080x2560</li>
</ul>',
                'filters' => 'porn,sex,sexy',
                'support_negative_prompt' => 1,
                'sizes' => '512x512,1024x1024,1920x1080,2560x1080,1800x1200,1200x1800,1080x1350,1280x1024,1080x1440,1024x768,1080x1920,1080x2560',
                'art_styles' => '3d model, Analog film, Anime, Cinematic, Comic book, Digital art, Enhance, Fantasy art, Isometric, Line art, Low poly, Modeling compound, Neon punk, Origami, Photographic, Pixel art, Tile texture',
                'lightning_styles' => 'Ambient, Backlight, Blue Hour, Cinematic, Cold, Dramatic, Foggy, Golden Hour, Hard, Natural, Neon, Studio, Warm',
                'moods' => 'Aggressive, Angry, Boring, Bright, Calm, Cheerful, Chilling, Colorful, Dark, Neutral',
                'max' => 4,
                'status' => 0,
                'created_at' => '2024-03-23 17:35:53',
                'updated_at' => '2024-11-04 11:43:57',
            ],
        ];

        foreach ($engines as $engine) {
            $exists = DB::table('engines')->where('alias', $engine['alias'])->exists();
            if (!$exists) {
                DB::table('engines')->insert($engine);
            }
        }
    }
}

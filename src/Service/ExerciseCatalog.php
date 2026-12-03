<?php

namespace App\Service;
class ExerciseCatalog
{
    private array $metadata = [];
    public const SOURCES = [
        "Gym App original" =>
            "https://raw.githubusercontent.com/luisaraujoc/free-exercise-db-api/main/data/exercises.json",
        "Free Exercise DB" =>
            "https://raw.githubusercontent.com/yuhonas/free-exercise-db/main/dist/exercises.json",
    ];
    public function __construct(
        private GymStore $store,
        private Nutrition $nutrition,
        private RemoteCache $cache,
        private Translator $translator,
    ) {}
    public function canonical(mixed $value): ?string
    {
        $raw = mb_strtolower(trim((string) $value));
        $extra = ['abdominals'=>'abs','core'=>'abs','core stabilizers'=>'abs','lower abs'=>'abs','lower abdominals'=>'abs','transverse abdominis'=>'abs','latissimus dorsi'=>'back','middle back'=>'back','thoracic spine'=>'back','thoracic spinal extensors'=>'back','thoracic spine muscles'=>'back','rhoboids'=>'back','erectors'=>'lowerback','spinal erectors'=>'lowerback','quadratus lumborum'=>'lowerback','pectoralis major'=>'chest','upper pectorals'=>'chest','upper chest'=>'chest','upper trapezius'=>'traps','middle trapezius'=>'traps','lower trapezius'=>'traps','gluteus maximus'=>'glutes','rectus femoris'=>'quads','vastus medialis'=>'quads','neck flexors'=>'neck','scalenes'=>'neck','infraspinatus'=>'shoulders','groin'=>'adductors'];
        if (isset($extra[$raw])) return $extra[$raw];
        $labels = $this->nutrition->catalog("MUSCLE_LABELS");
        $map = $this->nutrition->catalog("TARGET_TO_GROUP");
        if (isset($labels[$raw])) {
            return $raw;
        }
        if (isset($map[$raw])) {
            return $map[$raw];
        }
        if (str_contains($raw, "deltoid") || str_contains($raw, "deltoide")) {
            return "shoulders";
        }
        if (str_contains($raw, "triceps")) {
            return "triceps";
        }
        if (str_contains($raw, "biceps")) {
            return "biceps";
        }
        if (
            preg_match(
                "/forearm|wrist flex|wrist extens|flexor carpi|extensor carpi|^pronator /",
                $raw,
            )
        ) {
            return "forearms";
        }
        return null;
    }

    private function lines(mixed $v): array
    {
        if (is_array($v)) {
            return array_values(array_filter($v, "is_string"));
        }
        return is_string($v) && trim($v) !== "" ? [trim($v)] : [];
    }

    public function frenchName(string $name): string
    {
        $name = mb_strtolower($name);
        foreach ($this->nutrition->catalog("EXERCISE_PHRASES_FR") as [$en, $fr]) {
            $name = str_replace($en, $fr, $name);
        }
        $words = $this->nutrition->catalog("EXERCISE_WORDS_FR");
        return implode(" ", array_map(fn($w) => $words[$w] ?? $w, preg_split("/\s+/", $name)));
    }

    public function normalize(array $e, string $source, string $url): array
    {
        $target = (string) ($e["target"] ?? ($e["primaryMuscles"][0] ?? ($e["muscleGroup"] ?? "")));
        $group = $this->canonical($target);
        $name = (string) ($e["name"] ?? "");
        $part = strtolower($e["bodyPart"] ?? "");
        $mg = $this->canonical($e["muscleGroup"] ?? "");
        // A broad group is useful for filtering, but keep the precise provider target for display.
        if ($target === 'full body' && $part === 'cardio') $group = 'cardio';
        if (
            $part === "lower arms" ||
            preg_match(
                "/wrist curl|wrist extension|wrist flexion|wrist circle|forearm curl|reverse wrist/i",
                $name,
            )
        ) {
            $group = "forearms";
        } elseif ($part === "shoulders") {
            $group = $group ?? ($mg ?? "shoulders");
        } else {
            $group ??= $mg;
        }
        $primaryGroups = array_values(array_unique(array_filter([$group, ...array_map($this->canonical(...), $this->lines($e['primaryMuscles'] ?? []))])));
        $secondary = [];
        foreach ($this->lines($e["secondaryMuscles"] ?? []) as $m) {
            $g = $this->canonical($m);
            if ($g && !in_array($g, $primaryGroups, true)) {
                $secondary[] = $g;
            }
        }
        $videos = [
            "male" => RemoteCache::safeUrl($e["videos"]["male"] ?? ""),
            "female" => RemoteCache::safeUrl($e["videos"]["female"] ?? ""),
        ];
        $image = RemoteCache::safeUrl($e["gifUrl"] ?? ($e["imageUrl"] ?? ""));
        if (!$image && !empty($e["images"][0])) {
            $image =
                "https://raw.githubusercontent.com/yuhonas/free-exercise-db/main/exercises/" .
                implode("/", array_map("rawurlencode", explode("/", $e["images"][0])));
        }
        $thumbs = [
            "male" => RemoteCache::safeUrl($e["thumbnails"]["male"] ?? $image),
            "female" => RemoteCache::safeUrl($e["thumbnails"]["female"] ?? $image),
        ];
        $steps = $this->lines($e["steps"] ?? ($e["instructions"] ?? []));
        $description =
            (string) ($e["shortDescription"] ??
                ($e["description"] ??
                    (is_string($e["instructions"] ?? null) ? $e["instructions"] : "")));
        return [
            "id" => (string) ($e["id"] ?? hash("sha256", $name)),
            "source" => "remote",
            "source_name" => $source,
            "source_url" => $url,
            "name" => $name,
            "name_fr" => $this->frenchName($name),
            "target" => $target,
            "bodyPart" => $e["bodyPart"] ?? $group,
            "primaryGroup" => $group,
            "primaryGroups" => $primaryGroups,
            "secondaryGroups" => array_values(array_unique($secondary)),
            "secondaryMuscles" => $this->lines($e["secondaryMuscles"] ?? []),
            "equipment" => $e["equipment"] ?? "Non renseigné",
            "difficulty" => $e["difficulty"] ?? ($e["level"] ?? "intermediate"),
            "shortDescription" => $description,
            "description" => $description,
            "steps" => $steps,
            "formCues" => $this->lines($e["formCues"] ?? []),
            "commonMistakes" => $this->lines($e["commonMistakes"] ?? []),
            "breathing" => (string) ($e["breathing"] ?? ""),
            "compound" => (bool) ($e["compound"] ?? ($e["mechanic"] ?? "") === "compound"),
            "unilateral" => (bool) ($e["unilateral"] ?? false),
            "videos" => $videos,
            "thumbnails" => $thumbs,
            "gifUrl" => $image,
            "imageUrl" => $image,
            "fallbackImageUrl" => RemoteCache::safeUrl($e["fallbackImageUrl"] ?? ""),
            "aliases" => $this->lines($e["aliases"] ?? []),
        ];
    }

    private function storedExercises(): array
    {
        $row = $this->store->db()->fetchAssociative(
            "SELECT payload, imported_at FROM exercise_catalog WHERE source = ?",
            [self::SOURCES["Gym App original"]],
        );
        if (!$row) {
            $this->metadata = [
                "status" => "degraded",
                "source" => "Catalogue local de secours",
                "remote_count" => 0,
                "cached" => false,
                "stale" => false,
                "errors" => ["Le catalogue PostgreSQL n’a pas encore été importé."],
            ];
            return $this->local();
        }
        $items = json_decode($row["payload"], true, 64, JSON_THROW_ON_ERROR);
        $this->metadata = [
            "status" => "ok",
            "source" => "Gym App original",
            "source_url" => self::SOURCES["Gym App original"],
            "remote_count" => count($items),
            "imported_at" => $row["imported_at"],
            "storage" => "postgresql",
            "cached" => false,
            "stale" => false,
            "errors" => [],
        ];
        $media = array_fill_keys($this->store->db()->fetchFirstColumn("SELECT id FROM exercise_media"), true);
        $demonstrations = ExerciseDemonstrations::index();
        foreach ($items as &$item) {
            $item = $this->normalize($item, "Gym App original", self::SOURCES["Gym App original"]);
            foreach (["thumbnails", "videos"] as $type) {
                foreach ($item[$type] as &$url) {
                    $id = hash("sha256", $url);
                    $url = isset($media[$id]) ? "/api/exercices/media/" . $id : $url;
                }
                unset($url);
                $key = $demonstrations[$item['name']] ?? null;
                if ($key !== null) {
                    $id = ExerciseDemonstrations::mediaId($key, $type);
                    if (isset($media[$id])) {
                        $item[$type]['generic'] = '/api/exercices/media/'.$id;
                        $item['demoCredit'] = str_starts_with($key, 'ek-') ? 'everkinetic' : 'other';
                    }
                }
            }
            $item["imageUrl"] = $item["gifUrl"] = $item["fallbackImageUrl"] = "";
        }
        unset($item);
        return $items;
    }

    public function all(): array
    {
        $data = $this->store->isPostgreSql() ? $this->storedExercises() : $this->legacyExercises();
        $data = $this->withMachineGuides($data);
        $data = $this->illustratedMedia($data);
        $uid = $this->store->user()["id"] ?? null;
        if ($uid) {
            foreach ($this->store->db()->fetchAllAssociative(
                "SELECT * FROM custom_exercises WHERE user_id=?", [$uid],
            ) as $row) {
                $data[] = $this->custom($row);
            }
        }
        usort($data, fn ($a, $b) => strcasecmp($a["name"], $b["name"]));
        return array_map(fn($e) => $this->muscleProfile($e), $data);
    }

    /** Local editorial supplement, without replacing the imported PostgreSQL catalogue. */
    public function withMachineGuides(array $items): array
    {
        $guides = json_decode(file_get_contents(__DIR__.'/../../data/catalogues/machines-salle.json'), true, 64, JSON_THROW_ON_ERROR);
        $byName = [];
        foreach ($items as $i => $item) $byName[RemoteCache::normalize($item['name'])] = $i;
        foreach ($guides as $guide) {
            $key = RemoteCache::normalize($guide['name']);
            $index = $byName[$key] ?? null;
            $normalized = $this->normalize($guide, 'Fitensis – guide machines', $guide['guideUrl']);
            $normalized['name_fr'] = $guide['name_fr'];
            $normalized['machineGuide'] = true;
            $normalized['guideUrl'] = $guide['guideUrl'];
            $normalized['tutorialUrl'] = $guide['tutorialUrl'];
            $normalized['tutorialDirect'] = $guide['tutorialDirect'];
            if ($index !== null) {
                foreach (['id','videos','thumbnails','imageUrl','gifUrl','fallbackImageUrl','demoCredit'] as $field) {
                    if (isset($items[$index][$field])) $normalized[$field] = $items[$index][$field];
                }
                $normalized['aliases'] = array_values(array_unique([...$normalized['aliases'], ...($items[$index]['aliases'] ?? []), $items[$index]['name_fr'] ?? $items[$index]['name']]));
                $items[$index] = $normalized;
            } else {
                $items[] = $normalized;
            }
        }
        return $items;
    }

    /** Prefer the same illustrated still and clip for every built-in exercise. */
    private function illustratedMedia(array $items): array
    {
        $index = ExerciseDemonstrations::index();
        $available = $this->store->isPostgreSql()
            ? array_fill_keys($this->store->db()->fetchFirstColumn('SELECT id FROM exercise_media'), true) : [];
        foreach ($items as &$item) {
            $key = $index[$item['name']] ?? null;
            $item['thumbnails'] = $item['videos'] = [];
            $item['imageUrl'] = $item['gifUrl'] = $item['fallbackImageUrl'] = '';
            unset($item['demoCredit']);
            $item['illustrationOnly'] = true;
            if ($key === null) continue;
            $jpg = ExerciseDemonstrations::mediaId($key, 'thumbnails');
            $mp4 = ExerciseDemonstrations::mediaId($key, 'videos');
            if ($this->store->isPostgreSql() ? !isset($available[$jpg], $available[$mp4]) :
                (!ExerciseDemonstrations::localFile($jpg) || !ExerciseDemonstrations::localFile($mp4))) continue;
            $item['thumbnails']['generic'] = '/api/exercices/media/'.$jpg;
            $item['videos']['generic'] = '/api/exercices/media/'.$mp4;
            $item['demoCredit'] = str_starts_with($key, 'ek-') ? 'everkinetic' : 'other';
        }
        unset($item);
        return $items;
    }

    public function muscleProfile(array $e): array
    {
        $labels = $this->nutrition->catalog('MUSCLE_LABELS');
        $primary = $e['primaryGroup'] ?? null;
        $primaryGroups = $e['primaryGroups'] ?? array_values(array_filter([$primary]));
        $secondary = array_values(array_diff($e['secondaryGroups'] ?? [], $primaryGroups));
        $regions = ['chest'=>'Thorax','back'=>'Dos','traps'=>'Dos','lowerback'=>'Dos','shoulders'=>'Épaules','biceps'=>'Bras','triceps'=>'Bras','forearms'=>'Avant-bras','abs'=>'Tronc','obliques'=>'Tronc','glutes'=>'Bassin','quads'=>'Jambes','hamstrings'=>'Jambes','calves'=>'Jambes','adductors'=>'Jambes','abductors'=>'Bassin','serratus'=>'Thorax','neck'=>'Cou','cardio'=>'Corps entier','hipflexors'=>'Bassin / hanches','fibulars'=>'Jambes'];
        $precise = ['hip flexors'=>'Fléchisseurs de hanche','iliopsoas'=>'Ilio-psoas','peroneals'=>'Fibulaires','tibialis anterior'=>'Tibial antérieur','tibialis posterior'=>'Tibial postérieur','piriformis'=>'Piriforme','intercostals'=>'Intercostaux','ankles'=>'Chevilles','ankle stabilizers'=>'Stabilisateurs de cheville','achilles tendon'=>'Tendon d’Achille (structure non musculaire)','full body'=>'Corps entier','varies by movement'=>'Variable selon le mouvement','varies by machine'=>'Variable selon la machine','varies by machine (legs, glutes, arms)'=>'Variable selon la machine (jambes, fessiers, bras)'];
        $rawTarget = mb_strtolower(trim((string) ($e['target'] ?? '')));
        $e['primaryGroups'] = $primaryGroups;
        $e['primaryLabels'] = array_values(array_unique(array_map(fn($g) => $labels[$g] ?? $g, $primaryGroups)));
        if (isset($precise[$rawTarget])) $e['primaryLabels'] = [$precise[$rawTarget]];
        if (!$e['primaryLabels'] && $rawTarget !== '') $e['primaryLabels'] = [$e['target'] . ' (source)'];
        $e['primaryLabel'] = implode(', ', $e['primaryLabels']) ?: 'Non renseigné';
        $e['secondaryLabels'] = array_map(fn($g) => $labels[$g] ?? $g, $secondary);
        foreach ($e['secondaryMuscles'] ?? [] as $raw) {
            $group = $this->canonical($raw);
            if ($group === null) $e['secondaryLabels'][] = $precise[mb_strtolower(trim($raw))] ?? $raw . ' (source)';
        }
        $e['secondaryLabels'] = array_values(array_unique($e['secondaryLabels']));
        $bodyParts = ['upper legs'=>'Cuisses','lower legs'=>'Jambes','upper arms'=>'Bras','lower arms'=>'Avant-bras','waist'=>'Tronc','hips'=>'Bassin','cardio'=>'Corps entier','back'=>'Dos','chest'=>'Thorax','shoulders'=>'Épaules','neck'=>'Cou'];
        $bodyPart = mb_strtolower((string) ($e['bodyPart'] ?? ''));
        $e['bodyRegion'] = $rawTarget === 'hip flexors' ? 'Bassin / hanches' : ($rawTarget === 'peroneals' ? 'Jambes' : (implode(' / ', array_unique(array_filter(array_map(fn($g) => $regions[$g] ?? null, $primaryGroups)))) ?: ($bodyParts[$bodyPart] ?? $regions[$primary] ?? 'Non renseignée')));
        // Expose unmatched provider labels rather than claiming that a muscle is not involved.
        return $e;
    }

    public static function findByName(array $items, string $name): ?array
    {
        $key = RemoteCache::normalize($name);
        if ($key === '') return null;
        $matches = array_values(array_filter($items, fn($e) => in_array($key, array_map([RemoteCache::class, 'normalize'], [$e['name'], $e['name_fr'] ?? $e['name']]), true)));
        if (count($matches) === 1) return $matches[0];
        if ($matches) return null;
        $aliases = array_values(array_filter($items, fn($e) => in_array($key, array_map([RemoteCache::class, 'normalize'], $e['aliases'] ?? []), true)));
        return count($aliases) === 1 ? $aliases[0] : null;
    }

    private static function equipmentKey(string $value): string
    {
        $key = RemoteCache::normalize($value);
        return ['poids du corps'=>'body weight','bodyweight'=>'body weight','barre'=>'barbell','haltere'=>'dumbbell','halteres'=>'dumbbell','dumbbells'=>'dumbbell','poulie'=>'cable','elastique'=>'band','resistance band'=>'band','machine guidee'=>'leverage machine'][$key] ?? $key;
    }

    public static function alternatives(array $items, ?array $original, array $groups, array $excluded = [], string $equipment = ''): array
    {
        $ranked = [];
        $primary = $original['primaryGroup'] ?? null;
        $targets = $original['primaryGroups'] ?? ($primary ? [$primary] : []);
        if (!$targets) $targets = $groups;
        if (!$targets) return [];
        $excluded = array_map([RemoteCache::class, 'normalize'], $excluded);
        foreach ($items as $e) {
            if (!array_intersect($e['primaryGroups'] ?? [$e['primaryGroup'] ?? null], $targets) || ($original && $e['id'] === $original['id'])) continue;
            if (in_array(RemoteCache::normalize($e['name_fr'] ?? $e['name']), $excluded, true) || in_array(RemoteCache::normalize($e['name']), $excluded, true)) continue;
            if ($equipment !== '') {
                $requested = self::equipmentKey($equipment); $actual = self::equipmentKey($e['equipment']);
                if ($requested === 'machine') {
                    if (!in_array($actual, ['machine','leverage machine','smith machine','sled machine','cable'], true)) continue;
                } elseif ($requested !== $actual) continue;
            }
            $score = 10 + 6 * count(array_intersect($e['primaryGroups'] ?? [$e['primaryGroup'] ?? null], $targets)) + 3 * count(array_intersect($e['secondaryGroups'] ?? [], $groups));
            if ($original) {
                $score += 4 * count(array_intersect($e['secondaryGroups'] ?? [], $original['secondaryGroups'] ?? []));
                $score += ($e['equipment'] === $original['equipment']) ? 3 : 0;
                $score += (($e['compound'] ?? false) === ($original['compound'] ?? false)) ? 2 : 0;
                $score += (($e['difficulty'] ?? null) === ($original['difficulty'] ?? null)) ? 1 : 0;
            }
            $ranked[] = [$score, $e];
        }
        usort($ranked, fn($a,$b) => $b[0] <=> $a[0] ?: strcasecmp($a[1]['name'], $b[1]['name']));
        return array_map(fn($row) => $row[1], array_slice($ranked, 0, 8));
    }

    private function legacyExercises(): array
    {
        $data = [];
        $errors = [];
        $staleCandidate = null;
        foreach (self::SOURCES as $name => $url) {
            $r = $this->cache->json($url, [], 900);
            $p = $r["data"];
            $list = is_array($p) ? $p["data"] ?? ($p["exercises"] ?? $p) : [];
            if (!is_array($list) || !array_is_list($list) || !$list) {
                $errors[] = $name . " : réponse indisponible ou vide.";
                continue;
            }
            $items = [];
            foreach ($list as $e) {
                if (is_array($e) && is_string($e["name"] ?? null) && trim($e["name"]) !== "") {
                    $items[] = $this->normalize($e, $name, $url);
                }
            }
            if (!$items) {
                $errors[] = $name . " : format non reconnu.";
                continue;
            }
            $meta = [
                "status" => $r["stale"] ? "stale" : "ok",
                "remote_count" => count($items),
                "source" => $name,
                "source_url" => $url,
                "cached" => $r["cached"],
                "stale" => $r["stale"],
                "cache_ttl_seconds" => 900,
                "errors" => $errors,
            ];
            if ($r["stale"]) {
                $staleCandidate ??= [$items, $meta];
                continue;
            }
            $data = $items;
            $this->metadata = $meta;
            break;
        }
        if (!$data && $staleCandidate) {
            [$data, $this->metadata] = $staleCandidate;
            $this->metadata["errors"] = $errors;
        }
        if (!$data) {
            $data = $this->local();
            $this->metadata = [
                "status" => "degraded",
                "remote_count" => 0,
                "source" => "Catalogue local de secours",
                "source_url" => null,
                "cached" => false,
                "stale" => false,
                "cache_ttl_seconds" => 900,
                "errors" => $errors,
            ];
        }
        if ($data && ($this->metadata["source"] ?? null) === "Gym App original") {
            $url = self::SOURCES["Free Exercise DB"];
            $fallback = $this->cache->json($url, [], 86400);
            $images = [];
            $payload = $fallback["data"];
            $rows = is_array($payload) ? ($payload["data"] ?? $payload["exercises"] ?? $payload) : [];
            foreach (is_array($rows) ? $rows : [] as $row) {
                if (!is_array($row) || !is_string($row["name"] ?? null) || !is_string($row["images"][0] ?? null) || $row["images"][0] === "") {
                    continue;
                }
                $images[RemoteCache::normalize($row["name"])] = "https://raw.githubusercontent.com/yuhonas/free-exercise-db/main/exercises/" .
                    implode("/", array_map("rawurlencode", explode("/", $row["images"][0])));
            }
            foreach ($data as &$exercise) {
                $exercise["fallbackImageUrl"] = "";
                foreach ([$exercise["name"], ...$exercise["aliases"]] as $name) {
                    $image = $images[RemoteCache::normalize($name)] ?? "";
                    if ($image !== "") {
                        $exercise["fallbackImageUrl"] = $image;
                        break;
                    }
                }
            }
            unset($exercise);
        }
        return $data;
    }

    public function status(): array
    {
        if (!$this->metadata) {
            $this->all();
        }
        return $this->metadata;
    }

    /** A compact cached catalogue for the assistant; no user data and no remote fetch. */
    public function cachedSuggestions(int $limit = 40): array
    {
        $items = $this->store->isPostgreSql() ? $this->storedExercises() : [];
        if (!$this->store->isPostgreSql()) {
            foreach (self::SOURCES as $name => $url) {
                $cached = $this->cache->read($url . "?", 900);
                $data = $cached["data"] ?? [];
                $list = $data["data"] ?? ($data["exercises"] ?? $data);
                if (!is_array($list)) {
                    continue;
                }
                foreach ($list as $row) {
                    if (is_array($row) && isset($row["name"])) {
                        $items[] = $this->normalize($row, $name, $url);
                    }
                }
                if ($items) {
                    break;
                }
            }
        }
        $items = $items ?: $this->local();
        // Keep multiple muscle groups represented rather than the first alphabetic names only.
        $groups = [];
        foreach ($items as $item) {
            $group = $item["primaryGroup"] ?? "other";
            if (count($groups[$group] ?? []) < ($limit >= 120 ? 20 : 3)) {
                $groups[$group][] = [
                    "id" => $item["id"],
                    "name" => $item["name_fr"] ?? $item["name"],
                    "muscle" => $group,
                    "secondary_muscles" => $item["secondaryGroups"] ?? [],
                    "equipment" => $item["equipment"],
                    "difficulty" => $item["difficulty"] ?? "intermediate",
                ];
            }
        }
        $out = [];
        while (count($out) < $limit) {
            $added = false;
            foreach ($groups as &$group) {
                if ($group && count($out) < $limit) {
                    $out[] = array_shift($group);
                    $added = true;
                }
            }
            unset($group);
            if (!$added) {
                break;
            }
        }
        return $out;
    }

    public function details(string $id): ?array
    {
        $found = null;
        foreach ($this->all() as $e) {
            if ($e["id"] === $id) {
                $found = $e;
                break;
            }
        }
        if (!$found) {
            return null;
        }
        if ($found["source"] !== "remote" || !empty($found["machineGuide"])) {
            return $found + ["language" => "fr"];
        }
        $text = [
            "name" => $found["name"],
            "description" => $found["description"],
            "breathing" => $found["breathing"],
        ];
        foreach (["steps" => 8, "formCues" => 5, "commonMistakes" => 5] as $field => $max) {
            foreach (array_slice($found[$field], 0, $max) as $i => $v) {
                $text[$field . "_" . $i] = $v;
            }
        }
        $fr = $this->translator->many($text);
        $found["name_fr"] =
            $fr["name"] !== $found["name"] ? $fr["name"] : $found["name_fr"] ?? $found["name"];
        $found["description_original"] = $found["description"];
        $found["description"] = $found["shortDescription"] = $fr["description"];
        $found["breathing_original"] = $found["breathing"];
        $found["breathing"] = $fr["breathing"];
        foreach (["steps", "formCues", "commonMistakes"] as $field) {
            $found[$field . "_original"] = $found[$field];
            foreach ($found[$field] as $i => $v) {
                if (isset($fr[$field . "_" . $i])) {
                    $found[$field][$i] = $fr[$field . "_" . $i];
                }
            }
        }
        return $found + [
            "language" => "fr-or-original",
            "translation_note" => "Traduction automatique ; texte source conservé si indisponible.",
        ];
    }

    public function custom(array $row): array
    {
        $p = json_decode($row["payload"], true);
        $labels = $this->nutrition->catalog("MUSCLE_LABELS");
        $secondary = $p["secondary_muscles"] ?? [];
        return $this->muscleProfile([
            "id" => "custom-" . $row["id"],
            "customId" => (int) $row["id"],
            "source" => "custom",
            "ownerId" => (int) $row["user_id"],
            "name" => $p["name"],
            "bodyPart" => $p["primary_muscle"],
            "target" => $labels[$p["primary_muscle"]],
            "primaryGroup" => $p["primary_muscle"],
            "secondaryGroups" => $secondary,
            "secondaryMuscles" => array_map(fn($s) => $labels[$s], $secondary),
            "equipment" => $p["equipment"] ?? "Non renseigné",
            "difficulty" => $p["difficulty"] ?? "intermediate",
            "compound" => count($secondary) > 0,
            "unilateral" => false,
            "shortDescription" => $p["description"] ?? "",
            "description" => $p["description"] ?? "",
            "steps" => [],
            "formCues" => [],
            "commonMistakes" => [],
            "breathing" => "",
            "videos" => [
                "male" => $p["male_video_url"] ?? "",
                "female" => $p["female_video_url"] ?? "",
            ],
            "thumbnails" => ["male" => $p["image_url"] ?? "", "female" => $p["image_url"] ?? ""],
            "imageUrl" => $p["image_url"] ?? "",
            "gifUrl" => $p["image_url"] ?? "",
        ]);
    }

    private function local(): array
    {
        $data = [];
        if (!$data) {
            foreach (
                [
                    [
                        "Développé couché",
                        "chest",
                        "Barre",
                        "Dos stable, pieds au sol, descente contrôlée.",
                    ],
                    [
                        "Pompes",
                        "chest",
                        "Poids du corps",
                        "Gardez le corps aligné et contrôlez la descente.",
                    ],
                    [
                        "Tractions",
                        "back",
                        "Barre fixe",
                        "Évitez le balancement, contrôlez la remontée.",
                    ],
                    [
                        "Rowing haltère",
                        "back",
                        "Haltère",
                        "Gardez le dos stable et tirez le coude vers la hanche.",
                    ],
                    [
                        "Squat",
                        "quads",
                        "Barre",
                        "Restez gainé et adaptez la profondeur à votre mobilité.",
                    ],
                    [
                        "Presse à cuisses",
                        "quads",
                        "Machine",
                        "Conservez le bassin en contact avec le siège.",
                    ],
                    [
                        "Soulevé de terre roumain",
                        "hamstrings",
                        "Barre",
                        "Reculez les hanches, maintenez le dos stable.",
                    ],
                    [
                        "Hip thrust",
                        "glutes",
                        "Barre",
                        "Montez le bassin sans cambrer le bas du dos.",
                    ],
                    [
                        "Élévations latérales",
                        "shoulders",
                        "Haltères",
                        "Montez les bras sans élan et sans hausser les épaules.",
                    ],
                    [
                        "Développé épaules",
                        "shoulders",
                        "Haltères",
                        "Gardez les côtes basses et contrôlez la charge.",
                    ],
                    [
                        "Curl biceps",
                        "biceps",
                        "Haltères",
                        "Fixez les coudes et évitez de balancer le dos.",
                    ],
                    ["Extension triceps", "triceps", "Poulie", "Gardez les coudes près du corps."],
                    [
                        "Gainage",
                        "abs",
                        "Poids du corps",
                        "Gardez le bassin aligné et respirez régulièrement.",
                    ],
                    [
                        "Mollets debout",
                        "calves",
                        "Machine",
                        "Utilisez une amplitude contrôlée sans rebond.",
                    ],
                    [
                        "Fentes",
                        "glutes",
                        "Haltères",
                        "Gardez le genou aligné dans la direction du pied.",
                    ],
                ]
                as $i => [$name, $group, $eq, $desc]
            ) {
                $data[] = [
                    "id" => "local-" . $i,
                    "source" => "local",
                    "name" => $name,
                    "target" => $group,
                    "bodyPart" => $group,
                    "primaryGroup" => $group,
                    "secondaryGroups" => ([0=>["triceps","shoulders"],1=>["triceps","shoulders"],2=>["biceps"],3=>["biceps"],4=>["glutes"],5=>["glutes"],6=>["glutes","lowerback"],7=>["hamstrings"],9=>["triceps"],10=>["forearms"],14=>["quads"]][$i] ?? []),
                    "secondaryMuscles" => [],
                    "equipment" => $eq,
                    "difficulty" => "intermediate",
                    "shortDescription" => $desc,
                    "description" => $desc,
                    "steps" => [$desc],
                    "formCues" => [],
                    "commonMistakes" => [],
                    "breathing" => "Respirez régulièrement.",
                    "compound" => false,
                    "unilateral" => false,
                    "videos" => ["male" => "", "female" => ""],
                    "thumbnails" => ["male" => "", "female" => ""],
                    "gifUrl" => "",
                    "imageUrl" => "",
                ];
            }
        }
        return $data;
    }
}

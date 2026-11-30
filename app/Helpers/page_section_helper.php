<?php

/**
 * Page Section helper (Round 57, CMS rewire).
 *
 * Marketing pages keep their layout in code; their editable copy lives in
 * the page_sections table and is managed under Admin -> Page Sections.
 * Every call falls back to the default text baked into the view, so a
 * missing table, a missing row or a database failure can never blank or
 * break a public page: the site renders exactly as it did before the
 * rewire until an admin actually changes a value.
 */

if (! function_exists('page_sections_for')) {
    /**
     * All active sections for one page, as section_key => content.
     * Cached per request: one query per page render at most.
     */
    function page_sections_for(string $pageKey): array
    {
        static $cache = [];

        if (array_key_exists($pageKey, $cache)) {
            return $cache[$pageKey];
        }

        $map = [];

        try {
            $rows = (new \App\Models\PageSectionModel())
                ->where('page_key', $pageKey)
                ->where('is_active', 1)
                ->findAll();

            foreach ($rows as $row) {
                // An emptied field means "use the built-in text again",
                // never a blank slot on the public page.
                if (trim((string) $row->content) !== '') {
                    $map[(string) $row->section_key] = (string) $row->content;
                }
            }
        } catch (\Throwable $e) {
            log_message('error', 'Page sections load failed: ' . $e->getMessage());
            $map = [];
        }

        return $cache[$pageKey] = $map;
    }
}

if (! function_exists('page_section')) {
    /**
     * One editable text slot. Returns the admin-managed value when a row
     * exists, otherwise the default written in the view.
     */
    function page_section(string $pageKey, string $sectionKey, string $default = ''): string
    {
        $sections = page_sections_for($pageKey);

        return $sections[$sectionKey] ?? $default;
    }
}

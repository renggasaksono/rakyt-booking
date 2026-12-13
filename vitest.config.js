import { defineConfig } from 'vitest/config';

// Unit tests for the seller UI's pure helpers (resources/js/lib). No DOM.
export default defineConfig({
    test: {
        // The cloud package's tests run when it is present (ADR-0043).
        include: ['tests/js/**/*.test.js', 'packages/cloud/tests/js/**/*.test.js'],
        environment: 'node',
    },
});

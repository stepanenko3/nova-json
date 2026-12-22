<template>
    <PanelItem :index="index" :field="field">
        <template #value>
            <div
                v-if="field.table"
                class="border border-gray-200 dark:border-gray-700 rounded-lg overflow-x-auto"
            >
                <table class="w-full divide-y divide-gray-100 dark:divide-gray-700">
                    <thead class="bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th
                                v-for="fieldPayload in field.fields"
                                :key="fieldPayload.attribute"
                                class="uppercase text-gray-500 text-xxs tracking-wide py-2 px-3 text-left"
                            >
                                {{ fieldPayload.name }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr v-for="(row, rowIndex) of rows" :key="rowIndex">
                            <td v-for="rowField of row" :key="rowField.attribute" class="py-2 px-3 align-top">
                                <component
                                    :is="'index-' + rowField.component"
                                    :field="rowField"
                                    :resource-name="resourceName"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <template v-else>
                <div
                    class="flex flex-col px-6 py-2 border border-gray-200 dark:border-gray-700 rounded-lg mb-4"
                    v-for="(row, rowIndex) of rows"
                    :key="rowIndex"
                >
                    <component
                        v-for="rowField of row"
                        :key="rowField.attribute"
                        class="flex-grow"
                        :is="'detail-' + rowField.component"
                        :field="rowField"
                        :resource-name="resourceName"
                    />
                </div>
            </template>
        </template>
    </PanelItem>
</template>

<script setup>
import { computed } from "vue";
import rowValue from "../../../rowValue";

const props = defineProps({
    index: {
        type: Number,
        required: true,
    },
    resource: {
        type: Object,
        required: true,
    },
    resourceName: {
        type: String,
        required: true,
    },
    resourceId: {
        type: String,
        required: true,
    },
    field: {
        type: Object,
        required: true,
    },
});

const rows = computed(function () {
    return (props.field.value ?? []).map((value, rowIndex) =>
        props.field.fields.map((fieldPayload) => {
            const rowField = {
                ...fieldPayload,
                value: rowValue(value, fieldPayload.attribute),
                // Preview URLs of a stored file, nested rows' own overrides, ...
                ...props.field.rowOverrides?.[rowIndex]?.[fieldPayload.attribute],
            };

            // Nova's download route only knows top-level fields.
            if ("downloadable" in fieldPayload) {
                rowField.downloadable = false;
            }

            return rowField;
        }),
    );
});
</script>

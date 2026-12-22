<template>
    <DefaultField
        :field="currentField"
        :errors="errors"
        :show-help-text="showHelpText"
        :full-width-content="fullWidthContent"
    >
        <template #field>
            <div
                v-if="currentField.table && rows.length"
                class="border border-gray-200 dark:border-gray-700 rounded-lg mb-4 overflow-x-auto"
            >
                <table class="w-full divide-y divide-gray-100 dark:divide-gray-700">
                    <thead class="bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th
                                v-for="fieldPayload in currentField.fields"
                                :key="fieldPayload.attribute"
                                class="uppercase text-gray-500 text-xxs tracking-wide py-2 px-3 text-left"
                            >
                                {{ fieldPayload.name }}
                            </th>
                            <th v-if="!currentField.readonly" class="w-[1%]"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        <tr v-for="row in rows" :key="row.rowKey">
                            <td
                                v-for="rowField in row.fields"
                                :key="rowField.originalAttribute"
                                class="align-top"
                            >
                                <component
                                    :is="'form-' + rowField.component"
                                    v-bind="childProps(row, rowField)"
                                    :ref="(el) => setFieldRef(row.rowKey, rowField, el)"
                                    @change="() => update(row.rowKey, rowField.originalAttribute)"
                                />
                            </td>
                            <td v-if="!currentField.readonly" class="align-top py-3 px-3">
                                <Button
                                    type="button"
                                    state="danger"
                                    leading-icon="trash"
                                    @click="() => deleteRow(row.rowKey)"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <template v-else>
                <div
                    class="relative border border-gray-200 dark:border-gray-700 rounded-lg mb-4"
                    v-for="row in rows"
                    :key="row.rowKey"
                >
                    <component
                        v-for="rowField in row.fields"
                        :key="rowField.originalAttribute"
                        :is="'form-' + rowField.component"
                        v-bind="childProps(row, rowField)"
                        :ref="(el) => setFieldRef(row.rowKey, rowField, el)"
                        @change="() => update(row.rowKey, rowField.originalAttribute)"
                    />

                    <div v-if="!currentField.readonly" class="mb-3 px-3 md:!px-4">
                        <Button
                            type="button"
                            state="danger"
                            leading-icon="trash"
                            @click="() => deleteRow(row.rowKey)"
                        />
                    </div>
                </div>
            </template>

            <div
                v-if="!currentField.readonly"
                class="flex items-center py-5 md:py-2 px-6 md:px-8 md:mt-0 cursor-pointer border-2 font-bold border-dashed border-gray-200 dark:border-gray-700 hover:border-primary-500 rounded-lg"
                @click="addRow"
            >
                <Icon name="plus-circle" class="mr-2" />

                Add Row
            </div>
        </template>
    </DefaultField>
</template>

<script>
import { Button, Icon } from 'laravel-nova-ui'
import {
    DependentFormField,
    HandlesValidationErrors,
    mapProps,
} from "laravel-nova";
import { reactive, ref } from "vue";
import uniqueId from "lodash/uniqueId";
import rowValue from "../../../rowValue";

// Form key of a row's index in the stored value (see JsonRepeatable::ORIGIN).
const ORIGIN = "__origin";

export default {
    mixins: [DependentFormField, HandlesValidationErrors],

    components: {
        Icon,
        Button,
    },

    props: {
        ...mapProps(["resourceName", "resourceId", "field"]),
    },

    data: () => ({
        value: [],
        fieldsVersion: 0,
    }),

    setup() {
        // Per row, a stable id used in the rows' form names ("items[row-3][name]")
        // instead of their position, so names, refs and dependsOn listeners stay the
        // same when other rows are deleted; and the row's index in the stored value
        // (undefined for added rows), sent back so the server keeps what the form does
        // not resend, such as an uploaded file.
        const rowKeys = [];
        const origins = [];

        // The field objects each row's components get, made once per row: Nova form
        // fields put their fill() on that object (a File field puts one there that
        // appends the chosen file), so it must not be replaced by a fresh copy.
        const rowFields = new Map();
        const fieldRefs = ref({});

        return { rowKeys, origins, rowFields, fieldRefs };
    },

    watch: {
        "currentField.fields"() {
            this.rowFields.clear();
            this.fieldsVersion++;
        },
    },

    methods: {
        // Every row field fills the form data, also those the user has not changed.
        fill(formData) {
            this.rowKeys.forEach((rowKey, index) => {
                const origin = this.origins[index];

                if (origin !== undefined) {
                    formData.append(`${this.currentField.attribute}[${rowKey}][${ORIGIN}]`, origin);
                }

                (this.rowFields.get(rowKey) ?? []).forEach((rowField) => {
                    if (typeof rowField.fill === "function") {
                        rowField.fill(formData);

                        return;
                    }

                    this.fieldRefs[this.refKey(rowKey, rowField.originalAttribute)]?.fill?.(formData);
                });
            });
        },

        addRow() {
            const row = {};

            // Start the row with the fields' default() values (sent as rowDefault).
            this.currentField.fields.forEach((fieldPayload) => {
                if (fieldPayload.rowDefault !== undefined && fieldPayload.rowDefault !== null) {
                    row[fieldPayload.attribute] = fieldPayload.rowDefault;
                }
            });

            this.rowKeys.push(uniqueId("row-"));
            this.origins.push(undefined);
            this.value.push(row);

            this.emitChange();
        },

        deleteRow(rowKey) {
            const index = this.rowKeys.indexOf(rowKey);

            if (index === -1) {
                return;
            }

            this.rowKeys.splice(index, 1);
            this.origins.splice(index, 1);
            this.rowFields.delete(rowKey);

            Object.keys(this.fieldRefs)
                .filter((key) => key.startsWith(`${rowKey}.`))
                .forEach((key) => delete this.fieldRefs[key]);

            this.value.splice(index, 1);

            this.emitChange();
        },

        update(rowKey, originalAttribute) {
            const index = this.rowKeys.indexOf(rowKey);
            const fieldRef = this.fieldRefs[this.refKey(rowKey, originalAttribute)];

            if (index === -1 || !fieldRef) {
                return;
            }

            this.value[index][originalAttribute] = fieldRef.value;

            this.emitChange();
        },

        refKey(rowKey, originalAttribute) {
            return `${rowKey}.${originalAttribute}`;
        },

        setFieldRef(rowKey, rowField, el) {
            this.fieldRefs[this.refKey(rowKey, rowField.originalAttribute)] = el;
        },

        childProps(row, rowField) {
            const props = {
                resourceName: this.resourceName,
                resourceId: this.resourceId,
                editMode: this.editMode,
                mode: this.mode,
                showHelpText: this.showHelpText,
                field: rowField,
                errors: this.errors,
            };

            if (rowField.dependsOn && Object.keys(rowField.dependsOn).length > 0) {
                props.syncEndpoint = this.rowSyncEndpoint(row.rowKey, rowField);
            }

            return props;
        },

        // dependsOn of a row field: Nova's sync endpoints only know top-level fields, so
        // the field syncs through the package's route (RowFieldSyncController).
        rowSyncEndpoint(rowKey, rowField) {
            const query = new URLSearchParams({
                jsonPath: JSON.stringify(this.jsonPath),
                jsonField: rowField.originalAttribute,
                jsonRow: `${this.currentField.attribute}[${rowKey}]`,
                jsonValidationKey: rowField.validationKey,
            });
            const resourceId = this.resourceId ? `/${this.resourceId}` : "";

            return `/nova-vendor/stepanenko3/nova-json/${this.resourceName}/sync${resourceId}?${query}`;
        },

        makeRowField(fieldPayload, row, rowKey, origin) {
            const prefix = `${this.currentField.attribute}[${rowKey}]`;
            const rowField = {
                ...fieldPayload,
                value: rowValue(row, fieldPayload.attribute) ?? "",
                originalAttribute: fieldPayload.attribute,
                attribute: `${prefix}[${fieldPayload.attribute}]`,
                validationKey: `${this.currentField.validationKey}.${rowKey}.${fieldPayload.attribute}`,
                readonly: Boolean(this.currentField.readonly || fieldPayload.readonly),
                // Label above a full-width input, with Nova's compact padding: side by
                // side, each nesting level took 1/5 + 3/5 of an already narrow row (#24).
                stacked: true,
                fullWidth: true,
                compact: true,
                ...(this.currentField.table ? { withLabel: false } : {}),
                // Preview URLs of a stored file, nested rows' own overrides, ...
                ...(origin !== undefined ? this.currentField.rowOverrides?.[origin]?.[fieldPayload.attribute] : {}),
            };

            // Nova's file routes (download, delete) only know top-level fields: a file
            // in a row is replaced by uploading another one, or removed with its row.
            if ("deletable" in fieldPayload) {
                rowField.deletable = false;
                rowField.downloadable = false;
            }

            // A row field depending on fields of its own row listens to their changes
            // under their form names in this row.
            if (fieldPayload.dependsOn && typeof fieldPayload.dependsOn === "object") {
                rowField.dependsOn = Object.fromEntries(
                    Object.entries(fieldPayload.dependsOn).map(([key, value]) => [`${prefix}[${key}]`, value]),
                );
            }

            if (fieldPayload.component === "nova-json-repeatable-field") {
                rowField.jsonPath = [...this.jsonPath, fieldPayload.attribute];
            }

            return reactive(rowField);
        },

        syncRowKeys() {
            // Rows that came with the field's value are stored rows: index = origin.
            while (this.rowKeys.length < this.value.length) {
                this.origins.push(this.rowKeys.length);
                this.rowKeys.push(uniqueId("row-"));
            }

            this.rowKeys.length = this.value.length;
            this.origins.length = this.value.length;
        },

        emitChange() {
            if (this.field) {
                this.emitFieldValueChange(this.field.attribute, this.value);
            }
        },
    },

    computed: {
        // Attributes of the JsonRepeatable fields from the resource's down to this one,
        // to find this field's definition on the server.
        jsonPath() {
            return this.currentField.jsonPath ?? [this.currentField.attribute];
        },

        rows() {
            if (!this.value) {
                this.value = [];
            }

            this.fieldsVersion;
            this.syncRowKeys();

            return this.value.map((row, index) => {
                const rowKey = this.rowKeys[index];

                if (!this.rowFields.has(rowKey)) {
                    this.rowFields.set(
                        rowKey,
                        this.currentField.fields.map((fieldPayload) =>
                            this.makeRowField(fieldPayload, row, rowKey, this.origins[index]),
                        ),
                    );
                }

                return { rowKey, fields: this.rowFields.get(rowKey) };
            });
        },
    },
};
</script>

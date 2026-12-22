// The value of a row field. A field's attribute may use arrow notation
// ("attributes->name") to reach into nested objects of the row, as on the server.
export default function rowValue(row, attribute) {
    if (row === null || typeof row !== "object") {
        return undefined;
    }

    if (attribute in row || !attribute.includes("->")) {
        return row[attribute];
    }

    return attribute
        .split("->")
        .reduce((value, key) => (value !== null && typeof value === "object" ? value[key] : undefined), row);
}

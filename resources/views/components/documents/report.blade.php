@props(['locale', 'title', 'rows'])

<x-documents.layout :locale="$locale" :title="$title" sheet="report">
    <h1>{{ $title }}</h1>
    <table>
        @foreach ($rows as $row)
            <tr>
                @foreach ($row as $value)
                    <td>{{ (string) $value }}</td>
                @endforeach
            </tr>
        @endforeach
    </table>
</x-documents.layout>

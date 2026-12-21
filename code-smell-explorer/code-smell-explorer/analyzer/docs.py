"""Architectural layer classification for the FoodBridge Laravel application."""


def tags_for(fqcn):
    tags = []
    notes = {}
    if fqcn.startswith("App\\Http\\Controllers\\"):
        sub = fqcn[len("App\\Http\\Controllers\\"):]
        area = sub.split("\\")[0] if "\\" in sub else "Shared"
        tags.append("CONTROLLER")
        notes["CONTROLLER"] = "HTTP controller (%s)" % area
    elif fqcn.startswith("App\\Http\\Middleware\\"):
        tags.append("CONTROLLER")
        notes["CONTROLLER"] = "HTTP middleware"
    elif fqcn.startswith("App\\Models\\"):
        tags.append("MODEL")
        notes["MODEL"] = "Eloquent model"
    elif fqcn.startswith("App\\Enums\\"):
        tags.append("MODEL")
        notes["MODEL"] = "Domain enum"
    elif fqcn.startswith("App\\Services\\"):
        sub = fqcn[len("App\\Services\\"):]
        area = sub.split("\\")[0] if "\\" in sub else "Domain"
        tags.append("SERVICE")
        notes["SERVICE"] = "Application service (%s)" % area
    elif fqcn.startswith("App\\Exports\\"):
        tags.append("SERVICE")
        notes["SERVICE"] = "Excel export sheet / workbook"
    elif fqcn.startswith("App\\Http\\Requests\\"):
        tags.append("SUPPORT")
        notes["SUPPORT"] = "FormRequest validation"
    elif fqcn.startswith("App\\Console\\Commands\\"):
        tags.append("SUPPORT")
        notes["SUPPORT"] = "Artisan console command"
    elif fqcn.startswith("App\\Support\\"):
        tags.append("SUPPORT")
        notes["SUPPORT"] = "Support helper"
    elif fqcn.startswith("App\\Providers\\"):
        tags.append("SUPPORT")
        notes["SUPPORT"] = "Service provider"
    elif fqcn.startswith("App\\View\\"):
        tags.append("SUPPORT")
        notes["SUPPORT"] = "Blade view component"
    else:
        tags.append("SUPPORT")
        notes["SUPPORT"] = "Application class"
    return tags, notes

import pandas as pd
import numpy as np
from typing import List
from app.schemas.event_schemas import RawEvent

FEATURE_COLUMNS = [
    "tiempo_inactividad_seg",
    "frecuencia_clicks",
    "velocidad_scroll_px_s",
    "tiempo_permanencia_seg",
    "cambios_pestana"
]

class FeatureExtractor:
    """
    Transforma lotes de microinteracciones de Moodle (ventana temporal de ~5s)
    en un vector de características matemáticas 5D para el clasificador RandomForest.
    """

    @staticmethod
    def extract_features(
        events: List[RawEvent],
        window_duration_sec: float = 5.0,
        tiempo_permanencia_seccion: float = 15.0
    ) -> pd.DataFrame:
        if not events:
            # Letargo total o ausencia de interacción
            return pd.DataFrame([{
                "tiempo_inactividad_seg": float(window_duration_sec),
                "frecuencia_clicks": 0.0,
                "velocidad_scroll_px_s": 0.0,
                "tiempo_permanencia_seg": float(tiempo_permanencia_seccion),
                "cambios_pestana": 0
            }], columns=FEATURE_COLUMNS)

        # 1. Clics
        click_events = [e for e in events if e.tipo == "click"]
        frecuencia_clicks = float(len(click_events))

        # 2. Pestañas en segundo plano
        tab_events = [e for e in events if e.tipo in ("cambio_pestana", "visibilitychange")]
        cambios_pestana = int(len(tab_events))

        # 3. Velocidad de scroll (px/s)
        scroll_events = [e for e in events if e.tipo == "scroll"]
        total_scroll_px = 0.0
        for se in scroll_events:
            meta = se.metadatos or {}
            delta = abs(float(meta.get("delta_y", meta.get("pixels", meta.get("delta", 20.0)))))
            total_scroll_px += delta
        velocidad_scroll_px_s = float(total_scroll_px / max(window_duration_sec, 1.0))

        # 4. Inactividad
        inactividad_events = [e for e in events if e.tipo == "inactividad"]
        if inactividad_events:
            tiempos_inact = [float(e.metadatos.get("duracion_seg", 2.0)) for e in inactividad_events if e.metadatos]
            tiempo_inactividad_seg = sum(tiempos_inact) if tiempos_inact else 3.5
        else:
            total_active = len([e for e in events if e.tipo in ("scroll", "click", "mousemove")])
            if total_active >= 8:
                tiempo_inactividad_seg = max(0.1, 0.6 - (total_active * 0.02))
            elif total_active >= 3:
                tiempo_inactividad_seg = 1.8 - (total_active * 0.1)
            else:
                tiempo_inactividad_seg = 3.8

        if cambios_pestana > 0:
            tiempo_inactividad_seg = min(5.0, tiempo_inactividad_seg + (cambios_pestana * 1.5))

        tiempo_inactividad_seg = float(np.clip(tiempo_inactividad_seg, 0.0, window_duration_sec))
        velocidad_scroll_px_s = float(np.clip(velocidad_scroll_px_s, 0.0, 2000.0))
        tiempo_permanencia_seg = float(np.clip(tiempo_permanencia_seccion, 1.0, 300.0))

        feature_dict = {
            "tiempo_inactividad_seg": round(tiempo_inactividad_seg, 3),
            "frecuencia_clicks": round(frecuencia_clicks, 2),
            "velocidad_scroll_px_s": round(velocidad_scroll_px_s, 2),
            "tiempo_permanencia_seg": round(tiempo_permanencia_seg, 2),
            "cambios_pestana": int(cambios_pestana)
        }

        return pd.DataFrame([feature_dict], columns=FEATURE_COLUMNS)
